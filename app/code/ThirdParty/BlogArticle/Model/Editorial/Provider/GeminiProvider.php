<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial\Provider;

use Magento\Framework\HTTP\Client\CurlFactory;
use ThirdParty\BlogArticle\Model\Editorial\Settings;

class GeminiProvider implements LlmProviderInterface
{
    private const ENDPOINT_TEMPLATE = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    public function __construct(private CurlFactory $curlFactory)
    {
    }

    public function id(): string
    {
        return 'gemini';
    }

    public function label(): string
    {
        return 'Google Gemini';
    }

    public function completeJson(LlmRequest $request, ProviderCredentials $creds): LlmResponse
    {
        $this->assertCredentials($creds);

        $generationConfig = [
            'responseMimeType' => 'application/json',
            'maxOutputTokens' => Settings::clampMaxOutputTokens($request->maxOutputTokens ?? $creds->maxOutputTokens),
        ];
        if ($request->temperature !== null) {
            $generationConfig['temperature'] = $request->temperature;
        }

        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $request->systemPrompt]],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [['text' => $request->userPrompt]],
                ],
            ],
            'generationConfig' => $generationConfig,
        ];

        $url = $this->endpointForModel($creds->model);
        $start = microtime(true);
        $client = $this->createClient($creds->apiKey, 45);
        $client->post($url, json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $latencyMs = (int) round((microtime(true) - $start) * 1000);

        $status = (int) $client->getStatus();
        if ($status < 200 || $status >= 300) {
            throw new \RuntimeException(sprintf('Gemini request failed (HTTP %d).', $status));
        }

        try {
            $decoded = json_decode((string) $client->getBody(), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \RuntimeException('Gemini returned an unreadable response.');
        }

        if (!is_array($decoded)) {
            throw new \RuntimeException('Gemini returned an invalid response envelope.');
        }

        $rawText = $this->extractText($decoded);
        $data = LlmResponse::extractJsonObject($rawText);
        $usage = is_array($decoded['usageMetadata'] ?? null) ? $decoded['usageMetadata'] : [];

        return new LlmResponse(
            $data,
            $rawText,
            $this->id(),
            $creds->model,
            (int) ($usage['promptTokenCount'] ?? 0),
            (int) ($usage['candidatesTokenCount'] ?? 0),
            $latencyMs
        );
    }

    public function testConnection(ProviderCredentials $creds): ConnectionTestResult
    {
        if (!Settings::isValidModel($creds->model) || !$creds->hasKey()) {
            return new ConnectionTestResult(false, $this->id(), $creds->model, 0, 'Missing or invalid Gemini model or API key.');
        }

        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => 'Return only JSON: {"ok":true}.']],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [['text' => 'ping']],
                ],
            ],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'maxOutputTokens' => 16,
            ],
        ];

        $url = $this->endpointForModel($creds->model);
        $start = microtime(true);
        try {
            $client = $this->createClient($creds->apiKey, 10);
            $client->post($url, json_encode($payload, JSON_THROW_ON_ERROR));
            $latencyMs = (int) round((microtime(true) - $start) * 1000);
            $status = (int) $client->getStatus();
            if ($status < 200 || $status >= 300) {
                return new ConnectionTestResult(false, $this->id(), $creds->model, $latencyMs, sprintf('Gemini returned HTTP %d.', $status), $status);
            }
            $decoded = json_decode((string) $client->getBody(), true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($decoded) || $this->extractText($decoded) === '') {
                return new ConnectionTestResult(false, $this->id(), $creds->model, $latencyMs, 'Gemini returned an incomplete response.', $status);
            }
            return new ConnectionTestResult(true, $this->id(), $creds->model, $latencyMs, 'Connected to Google Gemini.', $status);
        } catch (\Throwable) {
            $latencyMs = (int) round((microtime(true) - $start) * 1000);
            return new ConnectionTestResult(false, $this->id(), $creds->model, $latencyMs, 'Could not connect to Google Gemini.', 0);
        }
    }

    private function endpointForModel(string $model): string
    {
        return sprintf(self::ENDPOINT_TEMPLATE, rawurlencode($model));
    }

    private function assertCredentials(ProviderCredentials $creds): void
    {
        if (!Settings::isValidModel($creds->model)) {
            throw new \InvalidArgumentException('Invalid Gemini model identifier.');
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
        // Never pass API keys in URL query strings where access logs or proxies may record them.
        $client->addHeader('x-goog-api-key', $apiKey);
        return $client;
    }

    /**
     * @param array<string, mixed> $response
     */
    private function extractText(array $response): string
    {
        $parts = [];
        $candidates = $response['candidates'] ?? null;
        if (is_array($candidates) && isset($candidates[0]) && is_array($candidates[0])) {
            $content = $candidates[0]['content'] ?? null;
            if (is_array($content) && is_array($content['parts'] ?? null)) {
                foreach ($content['parts'] as $part) {
                    if (!is_array($part) || !empty($part['thought'])) {
                        continue;
                    }
                    if (is_string($part['text'] ?? null)) {
                        $parts[] = $part['text'];
                    }
                }
            }
        }
        $text = trim(implode("\n", $parts));
        if ($text === '') {
            throw new \RuntimeException('Gemini returned an empty text response.');
        }
        return $text;
    }
}
