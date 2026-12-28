<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial\Provider;

final class LlmRequest
{
    /**
     * @param array<string, mixed>|null $jsonSchema
     * @param array<string, mixed> $metadata
     */
    public function __construct(
        public readonly string $systemPrompt,
        public readonly string $userPrompt,
        public readonly ?array $jsonSchema = null,
        public readonly ?int $maxOutputTokens = null,
        public readonly ?float $temperature = null,
        public readonly array $metadata = []
    ) {
    }
}
