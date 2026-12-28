<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial\Provider;

use Magento\Framework\HTTP\Client\CurlFactory;
use ThirdParty\BlogArticle\Model\Editorial\Settings;

class AnthropicProvider implements LlmProviderInterface
{
    private const ENDPOINT = 'https://api.anthropic.com/v1/messages';
    private const API_VERSION = '2023-06-01';

    public function __construct(private CurlFactory $curlFactory)
    {
    }

    public function id(): string
    {
        return 'anthropic';
    }

    public function label(): string
    {
        return 'Anthropic Claude';
    }

    public function completeJson(LlmRequest $request, ProviderCredentials $creds): LlmResponse
    {
        $this->assertCredentials($creds);

        $system = trim($request->systemPrompt)
            . "\nRespond with a single valid JSON object only. Do not include markdown fences or extra prose.";

        $payload = [
            'model' => $creds->model,
            'max_tokens' => Settings::clampMaxOutputTokens($request->maxOutputTokens ?? $creds->maxOutputTokens),
            'system' => $system,
            'messages' => [
                ['role' => 'user', 'content' => $request->userPrompt],
            ],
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
            throw new \RuntimeException(sprintf('Anthropic request failed (HTTP %d).', $status));
        }

        try {
            $decoded = json_decode((string) $client->getBody(), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \RuntimeException('Anthropic returned an unreadable response.');
        }

        if (!is_array($decoded)) {
            throw new \RuntimeException('Anthropic returned an invalid response envelope.');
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
            return new ConnectionTestResult(false, $this->id(), $creds->model, 0, 'Missing or invalid Anthropic model or API key.');
        }

        $payload = [
            'model' => $creds->model,
            'max_tokens' => 16,
            'system' => 'Respond with a single JSON object: {"ok":true}.',
            'messages' => [
                ['role' => 'user', 'content' => 'ping'],
            ],
        ];

        $start = microtime(true);
        try {
            $client = $this->createClient($creds->apiKey, 10);
            $client->post(self::ENDPOINT, json_encode($payload, JSON_THROW_ON_ERROR));
            $latencyMs = (int) round((microtime(true) - $start) * 1000);
            $status = (int) $client->getStatus();
            if ($status < 200 || $status >= 300) {
                return new ConnectionTestResult(false, $this->id(), $creds->model, $latencyMs, sprintf('Anthropic returned HTTP %d.', $status), $status);
            }
            $decoded = json_decode((string) $client->getBody(), true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($decoded) || $this->extractText($decoded) === '') {
                return new ConnectionTestResult(false, $this->id(), $creds->model, $latencyMs, 'Anthropic returned an incomplete response.', $status);
            }
            return new ConnectionTestResult(true, $this->id(), $creds->model, $latencyMs, 'Connected to Anthropic Claude.', $status);
        } catch (\Throwable) {
            $latencyMs = (int) round((microtime(true) - $start) * 1000);
            return new ConnectionTestResult(false, $this->id(), $creds->model, $latencyMs, 'Could not connect to Anthropic.', 0);
        }
    }

    private function assertCredentials(ProviderCredentials $creds): void
    {
        if (!Settings::isValidModel($creds->model)) {
            throw new \InvalidArgumentException('Invalid Anthropic model identifier.');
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
        $client->addHeader('x-api-key', $apiKey);
        $client->addHeader('anthropic-version', self::API_VERSION);
        return $client;
    }

    /**
     * @param array<string, mixed> $response
     */
    private function extractText(array $response): string
    {
        $parts = [];
        if (is_array($response['content'] ?? null)) {
            foreach ($response['content'] as $block) {
                if (is_array($block) && ($block['type'] ?? '') === 'text' && is_string($block['text'] ?? null)) {
                    $parts[] = $block['text'];
                }
            }
        }
        $text = trim(implode("\n", $parts));
        if ($text === '') {
            throw new \RuntimeException('Anthropic returned an empty text response.');
        }
        return $text;
    }
}
