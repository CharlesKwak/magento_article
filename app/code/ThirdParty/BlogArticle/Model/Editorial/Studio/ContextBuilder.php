<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial\Studio;

use ThirdParty\BlogArticle\Model\Analytics\Counters;
use ThirdParty\BlogArticle\Model\Config;
use ThirdParty\BlogArticle\Model\Discovery\ArticleText;
use ThirdParty\BlogArticle\Model\Discovery\PublicArticles;
use ThirdParty\BlogArticle\Model\Discovery\RobotsPolicy;
use ThirdParty\BlogArticle\Model\Health\CatalogSnapshot;
use ThirdParty\BlogArticle\Model\Health\Inspection;
use ThirdParty\BlogArticle\Model\PostFilter;
use ThirdParty\BlogArticle\Model\PostProductLink;
use ThirdParty\BlogArticle\Model\ResourceModel\Post\CollectionFactory;

/**
 * Gathers bounded, sanitized storefront & editorial context for AI Studio agents.
 */
class ContextBuilder
{
    public const MAX_SKUS = 8;
    public const MAX_ARTICLES = 25;
    public const MAX_CONTENT_CHARS = 12000;
    public const MAX_MCP_CALLS = 3;
    public const MAX_MCP_PAYLOAD_CHARS = 4000;

    public function __construct(
        private PostProductLink $links,
        private CatalogSnapshot $catalog,
        private Inspection $inspection,
        private Config $config,
        private CollectionFactory $posts,
        private PostFilter $filter,
        private Counters $analytics,
        private PublicArticles $publicArticles,
        private ?\ThirdParty\BlogArticle\Model\Mcp\Client $mcpClient = null,
        private ?\ThirdParty\BlogArticle\Model\Mcp\ExternalServerRegistry $mcpRegistry = null
    ) {
    }

    /**
     * Build structured untrusted source context for an agent run.
     *
     * @param array<string, mixed> $request
     * @return array{
     *     context: array<string, mixed>,
     *     mcp_used: list<array<string, mixed>>,
     *     warnings: list<string>
     * }
     */
    public function build(array $request): array
    {
        $storeId = (int) ($request['store_id'] ?? 0);
        if ($storeId < 1) {
            throw new \InvalidArgumentException('Invalid store.');
        }
        $postId = max(0, (int) ($request['post_id'] ?? 0));
        $warnings = [];

        $title = is_string($request['title'] ?? null) ? ArticleText::plainText($request['title'], 255) : '';
        $excerpt = is_string($request['excerpt'] ?? null) ? ArticleText::plainText($request['excerpt'], 600) : '';
        $author = is_string($request['author'] ?? null) ? ArticleText::plainText($request['author'], 255) : '';
        $metaRobots = is_string($request['meta_robots'] ?? null) ? trim($request['meta_robots']) : '';
        $rawContent = is_string($request['content'] ?? null)
            ? $request['content']
            : (is_string($request['html'] ?? null) ? $request['html'] : '');
        $visibleContent = mb_substr(ArticleText::visibleContent($rawContent), 0, self::MAX_CONTENT_CHARS, 'UTF-8');

        $brief = $this->decodeJsonOrArray($request['brief'] ?? null);
        $sitemap = $this->decodeJsonOrArray($request['sitemap'] ?? null);
        $wireframe = $this->decodeJsonOrArray($request['wireframe'] ?? null);
        if ($wireframe !== []) {
            $wireframe = WireframeCompiler::normalizeWireframe($wireframe);
        }
        $designPreset = DesignPresets::normalize(
            is_string($request['design_preset'] ?? null) ? $request['design_preset'] : null
        );
        $designTokens = DesignPresets::sanitizeTokenOverrides(
            $this->decodeJsonOrArray($request['design_tokens'] ?? null)
        );

        $catalogItems = $this->loadCatalog($request, $storeId);
        $storeAllowsDiscovery = $this->config->allowsDiscovery($storeId);

        $healthArticle = [
            'update_time' => is_string($request['update_time'] ?? null) ? $request['update_time'] : '',
            'creation_time' => is_string($request['creation_time'] ?? null) ? $request['creation_time'] : '',
            'meta_robots' => $metaRobots,
            'content' => $rawContent,
        ];
        $healthIssues = $this->inspection->inspect(
            $healthArticle,
            $catalogItems,
            time() - 180 * 86400,
            $storeAllowsDiscovery
        );

        $analyticsRows = $this->loadAnalytics($storeId, $postId);
        $relatedArticles = $storeAllowsDiscovery
            ? $this->loadRelatedArticles($storeId, $postId)
            : [];

        $websiteId = isset($request['website_id']) && is_numeric($request['website_id']) && (int) $request['website_id'] > 0
            ? (int) $request['website_id']
            : null;
        [$mcpContext, $mcpUsed, $mcpWarnings] = $this->gatherMcpContext($request, $websiteId);
        $warnings = array_merge($warnings, $mcpWarnings);

        return [
            'context' => [
                'article' => [
                    'post_id' => $postId,
                    'title' => $title,
                    'excerpt' => $excerpt,
                    'author' => $author,
                    'meta_robots' => $metaRobots,
                    'visible_text' => $visibleContent,
                ],
                'brief' => $brief,
                'sitemap' => $sitemap,
                'wireframe' => $wireframe,
                'design' => [
                    'preset' => $designPreset,
                    'tokens' => $designTokens,
                ],
                'catalog' => array_values($catalogItems),
                'health_issues' => $healthIssues,
                'analytics_30d' => $analyticsRows,
                'related_articles' => $relatedArticles,
                'mcp_context' => $mcpContext,
            ],
            'mcp_used' => $mcpUsed,
            'warnings' => $warnings,
        ];
    }

    /**
     * @param array<string, mixed> $request
     * @return list<array<string, mixed>>
     */
    private function loadCatalog(array $request, int $storeId): array
    {
        $rawRefs = $request['product_skus'] ?? $request['references'] ?? '';
        if (is_array($rawRefs)) {
            $tokens = [];
            foreach ($rawRefs as $entry) {
                if (is_string($entry) && trim($entry) !== '') {
                    $tokens[] = trim($entry);
                }
            }
            $refString = implode(',', $tokens);
        } elseif (is_string($rawRefs)) {
            $refString = trim($rawRefs);
            $tokens = $refString === '' ? [] : (preg_split('/[\s,;]+/', $refString, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        } else {
            throw new \InvalidArgumentException('Invalid product references.');
        }

        if ($tokens === []) {
            return [];
        }
        if (count($tokens) > self::MAX_SKUS) {
            throw new \InvalidArgumentException('Too many linked products (maximum 8).');
        }

        $ids = $this->links->resolveProductIds($refString);
        if ($ids === []) {
            return [];
        }

        $loaded = $this->catalog->load($ids, $storeId);
        $items = [];
        foreach ($loaded as $item) {
            if (!is_array($item)) {
                continue;
            }
            $row = [
                'id' => (int) ($item['id'] ?? 0),
                'sku' => (string) ($item['sku'] ?? ''),
                'name' => (string) ($item['name'] ?? ''),
                'problem' => $item['problem'] ?? null,
            ];
            if (isset($item['price']) && is_numeric($item['price'])) {
                $row['price'] = (float) $item['price'];
            }
            if (isset($item['currency']) && is_string($item['currency'])) {
                $row['currency'] = $item['currency'];
            }
            $items[] = $row;
        }
        return $items;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadAnalytics(int $storeId, int $postId): array
    {
        if ($postId <= 0) {
            return [];
        }
        try {
            $report = $this->analytics->report($storeId, 30);
        } catch (\Throwable) {
            return [];
        }
        if (!is_array($report)) {
            return [];
        }
        $rows = [];
        foreach ($report as $row) {
            if (!is_array($row) || (int) ($row['post_id'] ?? 0) !== $postId) {
                continue;
            }
            $rows[] = [
                'product_id' => (int) ($row['product_id'] ?? 0),
                'sku' => (string) ($row['sku'] ?? ''),
                'impressions' => (int) ($row['impressions'] ?? 0),
                'clicks' => (int) ($row['clicks'] ?? 0),
                'carts' => (int) ($row['carts'] ?? 0),
                'orders' => (int) ($row['orders'] ?? 0),
            ];
            if (count($rows) >= 10) {
                break;
            }
        }
        return $rows;
    }

    /**
     * @return list<array<string, string>>
     */
    private function loadRelatedArticles(int $storeId, int $excludePostId): array
    {
        try {
            $public = $this->publicArticles->latest(self::MAX_ARTICLES);
            if (is_array($public) && $public !== []) {
                $items = [];
                foreach (array_slice($public, 0, self::MAX_ARTICLES) as $article) {
                    if (!is_array($article)) {
                        continue;
                    }
                    $title = ArticleText::plainText((string) ($article['title'] ?? ''), 255);
                    $url = (string) ($article['url'] ?? '');
                    if ($title === '' || $url === '') {
                        continue;
                    }
                    $entry = ['title' => $title, 'url' => $url];
                    if (preg_match('~/blog/([^/?#]+)$~', $url, $m)) {
                        $entry['url_key'] = rawurldecode($m[1]);
                    }
                    $items[] = $entry;
                }
                if ($items !== []) {
                    return $items;
                }
            }
        } catch (\Throwable) {
            // Fall through to store-scoped collection query (needed in Adminhtml where current store is 0).
        }

        try {
            $collection = $this->posts->create();
            $this->filter->applyActiveOnly($collection);
            $this->filter->applyPublishedOnly($collection);
            $this->filter->applyStoreId($collection, $storeId);
            $this->filter->applyDefaultSort($collection);
            $collection->addFieldToSelect(['post_id', 'title', 'url_key', 'meta_robots'])->setPageSize(self::MAX_ARTICLES);

            $articles = [];
            foreach ($collection as $post) {
                if ((int) $post->getId() === $excludePostId) {
                    continue;
                }
                $key = trim((string) $post->getUrlKey());
                if ($key === '' || !RobotsPolicy::allowsDiscovery($post->getData('meta_robots'))) {
                    continue;
                }
                $articles[] = [
                    'title' => ArticleText::plainText((string) $post->getTitle(), 255),
                    'url_key' => $key,
                ];
                if (count($articles) >= self::MAX_ARTICLES) {
                    break;
                }
            }
            return $articles;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Collect optional pre-fetched or live outbound MCP tool results as bounded untrusted context.
     *
     * @param array<string, mixed> $request
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>, 2: list<string>}
     */
    private function gatherMcpContext(array $request, ?int $websiteId = null): array
    {
        $contextItems = [];
        $used = [];
        $warnings = [];

        $prefetched = $this->decodeJsonOrArray($request['mcp_context'] ?? null);
        if ($prefetched !== []) {
            $list = array_is_list($prefetched) ? $prefetched : [$prefetched];
            foreach (array_slice($list, 0, self::MAX_MCP_CALLS) as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $server = is_string($item['server'] ?? $item['server_id'] ?? null)
                    ? mb_substr(trim((string) ($item['server'] ?? $item['server_id'])), 0, 64, 'UTF-8')
                    : 'prefetched';
                $tool = is_string($item['tool'] ?? null)
                    ? mb_substr(trim($item['tool']), 0, 80, 'UTF-8')
                    : 'context';
                $payload = $this->boundMcpPayload($item['data'] ?? $item['result'] ?? $item['content'] ?? $item);
                $contextItems[] = [
                    'source' => 'mcp',
                    'server' => $server,
                    'tool' => $tool,
                    'data' => $payload,
                ];
                $used[] = ['server' => $server, 'tool' => $tool, 'mode' => 'prefetched'];
            }
        }

        $requestedCalls = $this->decodeJsonOrArray($request['mcp_requests'] ?? null);
        if ($requestedCalls !== [] && array_is_list($requestedCalls)) {
            if ($this->mcpClient === null || $this->mcpRegistry === null) {
                $warnings[] = 'Outbound MCP client is not configured; skipped live MCP tool calls.';
                return [$contextItems, $used, $warnings];
            }

            foreach (array_slice($requestedCalls, 0, self::MAX_MCP_CALLS) as $call) {
                if (!is_array($call)) {
                    continue;
                }
                $serverId = is_string($call['server_id'] ?? $call['server'] ?? null)
                    ? trim((string) ($call['server_id'] ?? $call['server']))
                    : '';
                $toolName = is_string($call['tool'] ?? null) ? trim($call['tool']) : '';
                $args = is_array($call['arguments'] ?? null) ? $call['arguments'] : [];
                if ($serverId === '' || $toolName === '') {
                    continue;
                }
                try {
                    $server = $this->resolveMcpServer($serverId, $websiteId);
                    if (!is_array($server)) {
                        $warnings[] = sprintf('MCP server "%s" was not found or is disabled.', $serverId);
                        continue;
                    }
                    $result = $this->invokeMcpTool($server, $toolName, $args);
                    if (is_array($result) && array_key_exists('ok', $result) && !$result['ok']) {
                        $warnings[] = sprintf('MCP tool "%s" on "%s" returned an error.', $toolName, $serverId);
                        continue;
                    }
                    $rawData = is_array($result) && array_key_exists('content', $result) ? $result['content'] : $result;
                    $contextItems[] = [
                        'source' => 'mcp',
                        'server' => $serverId,
                        'tool' => $toolName,
                        'data' => $this->boundMcpPayload($rawData),
                    ];
                    $used[] = ['server' => $serverId, 'tool' => $toolName, 'mode' => 'live'];
                } catch (\Throwable) {
                    $warnings[] = sprintf('MCP tool "%s" on "%s" could not be fetched.', $toolName, $serverId);
                }
            }
        }

        return [$contextItems, $used, $warnings];
    }

    private function resolveMcpServer(string $serverId, ?int $websiteId): mixed
    {
        if ($this->mcpRegistry === null) {
            return null;
        }
        $server = $this->mcpRegistry->get($serverId, $websiteId);
        if (!is_array($server) || (array_key_exists('enabled', $server) && !$server['enabled'])) {
            return null;
        }
        return $server;
    }

    /**
     * @param array<string, mixed> $server
     * @param array<string, mixed> $args
     */
    private function invokeMcpTool(array $server, string $toolName, array $args): mixed
    {
        if ($this->mcpClient === null) {
            throw new \RuntimeException('MCP client cannot invoke tools.');
        }
        return $this->mcpClient->callTool($server, $toolName, $args);
    }

    private function boundMcpPayload(mixed $data): string
    {
        if (is_string($data)) {
            return mb_substr(trim($data), 0, self::MAX_MCP_PAYLOAD_CHARS, 'UTF-8');
        }
        try {
            $encoded = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (\JsonException) {
            return '';
        }
        return mb_substr($encoded, 0, self::MAX_MCP_PAYLOAD_CHARS, 'UTF-8');
    }

    /**
     * @return array<mixed>
     */
    private function decodeJsonOrArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value) || trim($value) === '') {
            return [];
        }
        try {
            $decoded = json_decode($value, true, 64, JSON_THROW_ON_ERROR);
            return is_array($decoded) ? $decoded : [];
        } catch (\JsonException) {
            return [];
        }
    }
}
