<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial\Studio;

use Magento\Framework\App\ResourceConnection;

/**
 * Persists structured AI Studio state (Brief, Sitemap, Wireframe, Design preset/tokens, Agent runs) per post.
 * Always checks table existence before reading or writing so partial upgrades never break storefront rendering.
 */
class StateRepository
{
    public const TABLE = 'thirdparty_blogarticle_studio_state';
    public const MAX_AGENT_RUNS = 20;

    public function __construct(private ResourceConnection $resource)
    {
    }

    /**
     * @return array{
     *     post_id: int,
     *     brief: array<string, mixed>,
     *     sitemap: array<string, mixed>,
     *     wireframe: array<string, mixed>,
     *     design_preset: string,
     *     design_tokens: array<string, string>,
     *     agent_runs: list<array<string, mixed>>,
     *     updated_at: string
     * }|null
     */
    public function load(int $postId): ?array
    {
        if ($postId <= 0 || !$this->tableExists()) {
            return null;
        }
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $select = $connection->select()
            ->from($table)
            ->where('post_id = ?', $postId)
            ->limit(1);
        $row = $connection->fetchRow($select);
        if (!is_array($row) || $row === []) {
            return null;
        }

        return [
            'post_id' => $postId,
            'brief' => $this->decodeArray($row['brief_json'] ?? null),
            'sitemap' => $this->decodeArray($row['sitemap_json'] ?? null),
            'wireframe' => $this->decodeArray($row['wireframe_json'] ?? null),
            'design_preset' => DesignPresets::normalize(is_string($row['design_preset'] ?? null) ? $row['design_preset'] : null),
            'design_tokens' => DesignPresets::sanitizeTokenOverrides($this->decodeArray($row['design_tokens_json'] ?? null)),
            'agent_runs' => $this->normalizeAgentRuns($this->decodeArray($row['agent_runs_json'] ?? null)),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $state
     */
    public function save(int $postId, array $state): void
    {
        if ($postId <= 0 || !$this->tableExists()) {
            return;
        }

        $brief = is_array($state['brief'] ?? null) ? $state['brief'] : [];
        $sitemap = is_array($state['sitemap'] ?? null) ? $state['sitemap'] : [];
        $wireframe = is_array($state['wireframe'] ?? null)
            ? WireframeCompiler::normalizeWireframe($state['wireframe'])
            : ['blocks' => []];
        $designPreset = DesignPresets::normalize(
            is_string($state['design_preset'] ?? null) ? $state['design_preset'] : null
        );
        $designTokens = is_array($state['design_tokens'] ?? null)
            ? DesignPresets::sanitizeTokenOverrides($state['design_tokens'])
            : [];
        $agentRuns = is_array($state['agent_runs'] ?? null)
            ? $this->normalizeAgentRuns($state['agent_runs'])
            : [];

        $flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        $data = [
            'post_id' => $postId,
            'brief_json' => json_encode($brief, $flags),
            'sitemap_json' => json_encode($sitemap, $flags),
            'wireframe_json' => json_encode($wireframe, $flags),
            'design_preset' => $designPreset,
            'design_tokens_json' => json_encode($designTokens, $flags),
            'agent_runs_json' => json_encode($agentRuns, $flags),
        ];

        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $connection->insertOnDuplicate(
            $table,
            $data,
            ['brief_json', 'sitemap_json', 'wireframe_json', 'design_preset', 'design_tokens_json', 'agent_runs_json']
        );
    }

    /**
     * Lightweight storefront lookup: returns '' when default 'forma' or missing, else valid preset ID.
     */
    public function getDesignPreset(int $postId): string
    {
        if ($postId <= 0 || !$this->tableExists()) {
            return '';
        }
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $select = $connection->select()
            ->from($table, ['design_preset'])
            ->where('post_id = ?', $postId)
            ->limit(1);
        $value = $connection->fetchOne($select);
        if (!is_string($value) || trim($value) === '') {
            return '';
        }
        $normalized = DesignPresets::normalize($value);
        return $normalized === DesignPresets::DEFAULT_PRESET ? '' : $normalized;
    }

    public function delete(int $postId): void
    {
        if ($postId <= 0 || !$this->tableExists()) {
            return;
        }
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $connection->delete($table, ['post_id = ?' => $postId]);
    }

    private function tableExists(): bool
    {
        $connection = $this->resource->getConnection();
        return $connection->isTableExists($this->resource->getTableName(self::TABLE));
    }

    /**
     * @return array<mixed>
     */
    private function decodeArray(mixed $raw): array
    {
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        try {
            $decoded = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
            return is_array($decoded) ? $decoded : [];
        } catch (\JsonException) {
            return [];
        }
    }

    /**
     * Keep at most MAX_AGENT_RUNS (20) bounded entries.
     *
     * @param array<mixed> $runs
     * @return list<array<string, mixed>>
     */
    private function normalizeAgentRuns(array $runs): array
    {
        $clean = [];
        foreach ($runs as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $clean[] = [
                'agent' => is_string($entry['agent'] ?? null) ? mb_substr(trim($entry['agent']), 0, 48, 'UTF-8') : '',
                'stage' => is_string($entry['stage'] ?? null) ? mb_substr(trim($entry['stage']), 0, 32, 'UTF-8') : '',
                'action' => is_string($entry['action'] ?? null) ? mb_substr(trim($entry['action']), 0, 64, 'UTF-8') : '',
                'summary' => is_string($entry['summary'] ?? null) ? mb_substr(trim($entry['summary']), 0, 500, 'UTF-8') : '',
                'timestamp' => is_string($entry['timestamp'] ?? null)
                    ? mb_substr(trim($entry['timestamp']), 0, 40, 'UTF-8')
                    : gmdate('c'),
                'usage' => is_array($entry['usage'] ?? null) ? $entry['usage'] : [],
            ];
        }
        if (count($clean) > self::MAX_AGENT_RUNS) {
            $clean = array_slice($clean, -self::MAX_AGENT_RUNS);
        }
        return array_values($clean);
    }
}
