<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial\Provider;

use Magento\Framework\HTTP\Client\CurlFactory;
use ThirdParty\BlogArticle\Model\Editorial\Settings;

class OpenAiCompatibleProvider implements LlmProviderInterface
{
    /** @var callable(string): array<int, string>|null */
    private $dnsResolver = null;

    public function __construct(private CurlFactory $curlFactory)
    {
    }

    /**
     * Optional resolver injection for deterministic unit tests (kept out of DI constructor).
     *
     * @param callable(string): array<int, string>|null $dnsResolver
     */
    public function setDnsResolver(?callable $dnsResolver): void
    {
        $this->dnsResolver = $dnsResolver;
    }

    public function id(): string
    {
        return 'openai_compatible';
    }

    public function label(): string
    {
        return 'OpenAI-Compatible Endpoint';
    }

    public function completeJson(LlmRequest $request, ProviderCredentials $creds): LlmResponse
    {
        $this->assertCredentials($creds);
        $endpoint = $this->resolveEndpoint($creds->customEndpoint);
        $isResponsesApi = $this->isResponsesEndpoint($endpoint);

        if ($isResponsesApi) {
            $payload = [
                'model' => $creds->model,
                'store' => false,
                'max_output_tokens' => Settings::clampMaxOutputTokens($request->maxOutputTokens ?? $creds->maxOutputTokens),
                'instructions' => $request->systemPrompt,
                'input' => $request->userPrompt,
                'text' => ['format' => ['type' => 'json_object']],
            ];
        } else {
            $payload = [
                'model' => $creds->model,
                'max_tokens' => Settings::clampMaxOutputTokens($request->maxOutputTokens ?? $creds->maxOutputTokens),
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    ['role' => 'system', 'content' => $request->systemPrompt],
                    ['role' => 'user', 'content' => $request->userPrompt],
                ],
            ];
        }
        if ($request->temperature !== null) {
            $payload['temperature'] = $request->temperature;
        }

        $start = microtime(true);
        $client = $this->createClient($creds->apiKey, 45);
        $client->post($endpoint, json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $latencyMs = (int) round((microtime(true) - $start) * 1000);

        $status = (int) $client->getStatus();
        if ($status < 200 || $status >= 300) {
            throw new \RuntimeException(sprintf('OpenAI-compatible request failed (HTTP %d).', $status));
        }

        try {
            $decoded = json_decode((string) $client->getBody(), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \RuntimeException('OpenAI-compatible endpoint returned an unreadable response.');
        }

        if (!is_array($decoded)) {
            throw new \RuntimeException('OpenAI-compatible endpoint returned an invalid response envelope.');
        }

        $rawText = $isResponsesApi ? $this->extractResponsesText($decoded) : $this->extractChatText($decoded);
        $data = LlmResponse::extractJsonObject($rawText);
        $usage = is_array($decoded['usage'] ?? null) ? $decoded['usage'] : [];

        return new LlmResponse(
            $data,
            $rawText,
            $this->id(),
            $creds->model,
            (int) ($usage['prompt_tokens'] ?? $usage['input_tokens'] ?? 0),
            (int) ($usage['completion_tokens'] ?? $usage['output_tokens'] ?? 0),
            $latencyMs
        );
    }

    public function testConnection(ProviderCredentials $creds): ConnectionTestResult
    {
        if (!Settings::isValidModel($creds->model) || !$creds->hasKey()) {
            return new ConnectionTestResult(false, $this->id(), $creds->model, 0, 'Missing or invalid model or API key.');
        }

        try {
            $endpoint = $this->resolveEndpoint($creds->customEndpoint);
        } catch (\InvalidArgumentException $e) {
            return new ConnectionTestResult(false, $this->id(), $creds->model, 0, $e->getMessage());
        }

        $isResponsesApi = $this->isResponsesEndpoint($endpoint);
        $payload = $isResponsesApi
            ? [
                'model' => $creds->model,
                'store' => false,
                'max_output_tokens' => 16,
                'instructions' => 'Return only JSON: {"ok":true}.',
                'input' => 'ping',
                'text' => ['format' => ['type' => 'json_object']],
            ]
            : [
                'model' => $creds->model,
                'max_tokens' => 16,
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    ['role' => 'system', 'content' => 'Return only JSON: {"ok":true}.'],
                    ['role' => 'user', 'content' => 'ping'],
                ],
            ];

        $start = microtime(true);
        try {
            $client = $this->createClient($creds->apiKey, 10);
            $client->post($endpoint, json_encode($payload, JSON_THROW_ON_ERROR));
            $latencyMs = (int) round((microtime(true) - $start) * 1000);
            $status = (int) $client->getStatus();
            if ($status < 200 || $status >= 300) {
                return new ConnectionTestResult(
                    false,
                    $this->id(),
                    $creds->model,
                    $latencyMs,
                    sprintf('Endpoint returned HTTP %d.', $status),
                    $status
                );
            }
            $decoded = json_decode((string) $client->getBody(), true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($decoded)) {
                return new ConnectionTestResult(false, $this->id(), $creds->model, $latencyMs, 'Endpoint returned an invalid response.', $status);
            }
            $text = $isResponsesApi ? $this->extractResponsesText($decoded) : $this->extractChatText($decoded);
            if ($text === '') {
                return new ConnectionTestResult(false, $this->id(), $creds->model, $latencyMs, 'Endpoint returned an empty response.', $status);
            }
            return new ConnectionTestResult(true, $this->id(), $creds->model, $latencyMs, 'Connected to OpenAI-compatible endpoint.', $status);
        } catch (\Throwable) {
            $latencyMs = (int) round((microtime(true) - $start) * 1000);
            return new ConnectionTestResult(false, $this->id(), $creds->model, $latencyMs, 'Could not connect to custom endpoint.', 0);
        }
    }

    private function resolveEndpoint(string $customEndpoint): string
    {
        $validated = EndpointGuard::validateUrl(trim($customEndpoint), false, $this->dnsResolver);
        $path = (string) (parse_url($validated, PHP_URL_PATH) ?? '');
        $trimmedPath = rtrim($path, '/');

        if (str_ends_with($trimmedPath, '/chat/completions') || str_ends_with($trimmedPath, '/responses')) {
            return $validated;
        }

        $queryPos = strpos($validated, '?');
        if ($queryPos !== false) {
            $base = rtrim(substr($validated, 0, $queryPos), '/');
            $query = substr($validated, $queryPos);
            return $base . '/chat/completions' . $query;
        }

        return rtrim($validated, '/') . '/chat/completions';
    }

    private function isResponsesEndpoint(string $url): bool
    {
        $path = rtrim((string) (parse_url($url, PHP_URL_PATH) ?? ''), '/');
        return str_ends_with($path, '/responses');
    }

    private function assertCredentials(ProviderCredentials $creds): void
    {
        if (!Settings::isValidModel($creds->model)) {
            throw new \InvalidArgumentException('Invalid model identifier.');
        }
        if (!$creds->hasKey()) {
            throw new \RuntimeException('Check the AI provider credentials.');
        }
    }

    private function createClient(string $apiKey, int $timeout): object
    {
        $client = $this->curlFactory->create();
        $client->setTimeout($timeout);
        $client->setOption(CURLOPT_CONNECTTIMEOUT, 5);
        $client->setOption(CURLOPT_FOLLOWLOCATION, false);
        $client->addHeader('Content-Type', 'application/json');
        $client->addHeader('Authorization', 'Bearer ' . $apiKey);
        return $client;
    }

    /**
     * @param array<string, mixed> $response
     */
    private function extractChatText(array $response): string
    {
        $choices = $response['choices'] ?? null;
        if (!is_array($choices) || !isset($choices[0]) || !is_array($choices[0])) {
            throw new \RuntimeException('OpenAI-compatible endpoint returned no choices.');
        }
        $message = $choices[0]['message'] ?? null;
        if (!is_array($message)) {
            throw new \RuntimeException('OpenAI-compatible endpoint returned no message.');
        }
        $content = $message['content'] ?? null;
        if (is_string($content)) {
            $text = trim($content);
        } elseif (is_array($content)) {
            $parts = [];
            foreach ($content as $part) {
                if (is_array($part) && ($part['type'] ?? '') === 'text' && is_string($part['text'] ?? null)) {
                    $parts[] = $part['text'];
                }
            }
            $text = trim(implode("\n", $parts));
        } else {
            $text = '';
        }

        if ($text === '') {
            throw new \RuntimeException('OpenAI-compatible endpoint returned empty content.');
        }
        return $text;
    }

    /**
     * @param array<string, mixed> $response
     */
    private function extractResponsesText(array $response): string
    {
        $parts = [];
        if (is_array($response['output'] ?? null)) {
            foreach ($response['output'] as $item) {
                if (!is_array($item) || ($item['type'] ?? '') !== 'message' || !is_array($item['content'] ?? null)) {
                    continue;
                }
                foreach ($item['content'] as $part) {
                    if (is_array($part) && ($part['type'] ?? '') === 'output_text' && is_string($part['text'] ?? null)) {
                        $parts[] = $part['text'];
                    }
                }
            }
        }
        if ($parts === [] && is_string($response['output_text'] ?? null)) {
            $parts[] = $response['output_text'];
        }
        $text = trim(implode("\n", $parts));
        if ($text === '') {
            throw new \RuntimeException('OpenAI-compatible endpoint returned empty content.');
        }
        return $text;
    }
}
