<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial\Provider;

final class LlmResponse
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public readonly array $data,
        public readonly string $rawText,
        public readonly string $provider,
        public readonly string $model,
        public readonly int $inputTokens = 0,
        public readonly int $outputTokens = 0,
        public readonly int $latencyMs = 0
    ) {
    }

    /**
     * @return array{
     *     input_tokens: int,
     *     output_tokens: int,
     *     total_tokens: int,
     *     latency_ms: int,
     *     provider: string,
     *     model: string
     * }
     */
    public function usage(): array
    {
        return [
            'input_tokens' => $this->inputTokens,
            'output_tokens' => $this->outputTokens,
            'total_tokens' => $this->inputTokens + $this->outputTokens,
            'latency_ms' => $this->latencyMs,
            'provider' => $this->provider,
            'model' => $this->model,
        ];
    }

    /**
     * Extract a JSON object from raw provider output, handling optional fenced ```json blocks.
     *
     * @return array<string, mixed>
     */
    public static function extractJsonObject(string $rawText): array
    {
        $text = trim(preg_replace('/^\xEF\xBB\xBF/', '', $rawText) ?? $rawText);
        if ($text === '') {
            throw new \RuntimeException('AI provider returned an empty response.');
        }

        $candidates = [$text];
        if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/is', $text, $match)) {
            $candidates[] = trim($match[1]);
        }
        $firstBrace = strpos($text, '{');
        $lastBrace = strrpos($text, '}');
        if ($firstBrace !== false && $lastBrace !== false && $lastBrace > $firstBrace) {
            $candidates[] = substr($text, $firstBrace, $lastBrace - $firstBrace + 1);
        }

        foreach (array_unique($candidates) as $candidate) {
            try {
                $decoded = json_decode($candidate, true, 64, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                continue;
            }
            if (is_array($decoded) && ($decoded === [] || !array_is_list($decoded))) {
                return $decoded;
            }
        }

        throw new \RuntimeException('AI provider did not return a valid JSON object.');
    }
}
