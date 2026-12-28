<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial\Agent;

interface AgentInterface
{
    public function id(): string;

    public function label(): string;

    public function role(): string;

    /**
     * @return list<string>
     */
    public function stages(): array;

    /**
     * @return list<string>
     */
    public function actions(): array;

    public function buildSystemPrompt(string $stage, string $action, string $language): string;

    /**
     * Validate and normalize decoded JSON output into a safe stage patch array.
     *
     * @param array<string, mixed> $decoded
     * @return array<string, mixed>
     */
    public function normalizePatch(string $stage, array $decoded): array;
}
