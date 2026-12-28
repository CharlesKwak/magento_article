<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial\Provider;

use Magento\Framework\HTTP\Client\CurlFactory;
use ThirdParty\BlogArticle\Model\Editorial\Settings;

class OpenAiProvider implements LlmProviderInterface
{
    private const ENDPOINT = 'https://api.openai.com/v1/responses';

    public function __construct(private CurlFactory $curlFactory)
    {
    }

    public function id(): string
    {
        return 'openai';
    }

    public function label(): string
    {
        return 'OpenAI';
    }

    public function completeJson(LlmRequest $request, ProviderCredentials $creds): LlmResponse
    {
        $this->assertCredentials($creds);

        $format = $request->jsonSchema !== null
            ? [
                'type' => 'json_schema',
                'name' => 'studio_response',
                'strict' => false,
                'schema' => $request->jsonSchema,
            ]
            : ['type' => 'json_object'];

        $payload = [
            'model' => $creds->model,
            'store' => false,
            'max_output_tokens' => Settings::clampMaxOutputTokens($request->maxOutputTokens ?? $creds->maxOutputTokens),
            'instructions' => $request->systemPrompt,
            'input' => $request->userPrompt,
            'text' => ['format' => $format],
        ];
        if ($request->temperature !== null) {
            $payload['temperature'] = $request->temperature;
        }

        $start = microtime(true);
        $client = $this->createClient($creds->apiKey, 45);
        $client->post(self::ENDPOINT, json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $latencyMs = (int) round((microtime(true) - $start) * 1000);

        $status = (int) $client->getStatus();
        if ($status < 200 || $status >= 300) {
            throw new \RuntimeException(sprintf('OpenAI request failed (HTTP %d).', $status));
        }

        try {
            $decoded = json_decode((string) $client->getBody(), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \RuntimeException('OpenAI returned an unreadable response.');
        }

        if (!is_array($decoded)) {
            throw new \RuntimeException('OpenAI returned an invalid response envelope.');
        }

        $rawText = $this->extractText($decoded);
        $data = LlmResponse::extractJsonObject($rawText);
        $usage = is_array($decoded['usage'] ?? null) ? $decoded['usage'] : [];

        return new LlmResponse(
            $data,
            $rawText,
            $this->id(),
            $creds->model,
            (int) ($usage['input_tokens'] ?? 0),
            (int) ($usage['output_tokens'] ?? 0),
            $latencyMs
        );
    }

    public function testConnection(ProviderCredentials $creds): ConnectionTestResult
    {
        if (!Settings::isValidModel($creds->model) || !$creds->hasKey()) {
            return new ConnectionTestResult(false, $this->id(), $creds->model, 0, 'Missing or invalid OpenAI model or API key.');
        }

        $payload = [
            'model' => $creds->model,
            'store' => false,
            'max_output_tokens' => 16,
            'instructions' => 'Return only JSON: {"ok":true}.',
            'input' => 'ping',
            'text' => ['format' => ['type' => 'json_object']],
        ];

        $start = microtime(true);
        try {
            $client = $this->createClient($creds->apiKey, 10);
            $client->post(self::ENDPOINT, json_encode($payload, JSON_THROW_ON_ERROR));
            $latencyMs = (int) round((microtime(true) - $start) * 1000);
            $status = (int) $client->getStatus();
            if ($status < 200 || $status >= 300) {
                return new ConnectionTestResult(false, $this->id(), $creds->model, $latencyMs, sprintf('OpenAI returned HTTP %d.', $status), $status);
            }
            $decoded = json_decode((string) $client->getBody(), true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($decoded) || $this->extractText($decoded) === '') {
                return new ConnectionTestResult(false, $this->id(), $creds->model, $latencyMs, 'OpenAI returned an incomplete response.', $status);
            }
            return new ConnectionTestResult(true, $this->id(), $creds->model, $latencyMs, 'Connected to OpenAI.', $status);
        } catch (\Throwable) {
            $latencyMs = (int) round((microtime(true) - $start) * 1000);
            return new ConnectionTestResult(false, $this->id(), $creds->model, $latencyMs, 'Could not connect to OpenAI.', 0);
        }
    }

    private function assertCredentials(ProviderCredentials $creds): void
    {
        if (!Settings::isValidModel($creds->model)) {
            throw new \InvalidArgumentException('Invalid OpenAI model identifier.');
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
    private function extractText(array $response): string
    {
        if (isset($response['status']) && $response['status'] !== 'completed') {
            throw new \RuntimeException('OpenAI returned an incomplete response.');
        }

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
            throw new \RuntimeException('OpenAI returned an empty text response.');
        }
        return $text;
    }
}
