<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Mcp;

use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Api\Data\PostInterface;
use ThirdParty\BlogArticle\Api\PostRepositoryInterface;
use ThirdParty\BlogArticle\Model\Analytics\Counters as AnalyticsCounters;
use ThirdParty\BlogArticle\Model\Editorial\Settings as EditorialSettings;
use ThirdParty\BlogArticle\Model\Editorial\Studio\DesignPresets;
use ThirdParty\BlogArticle\Model\Editorial\Studio\StateRepository;
use ThirdParty\BlogArticle\Model\Editorial\Studio\StudioOrchestrator;
use ThirdParty\BlogArticle\Model\Editorial\Studio\WireframeCompiler;
use ThirdParty\BlogArticle\Model\Editorial\Studio\WireframeParser;
use ThirdParty\BlogArticle\Model\Health\CatalogSnapshot;
use ThirdParty\BlogArticle\Model\Health\Report as HealthReport;
use ThirdParty\BlogArticle\Model\Post;
use ThirdParty\BlogArticle\Model\PostFactory;
use ThirdParty\BlogArticle\Model\PostFilter;
use ThirdParty\BlogArticle\Model\PostProductLink;
use ThirdParty\BlogArticle\Model\PostWriter;
use ThirdParty\BlogArticle\Model\ResourceModel\Post\CollectionFactory as PostCollectionFactory;
use ThirdParty\BlogArticle\Model\UrlKeyGenerator;

/**
 * Inbound Model Context Protocol (MCP) JSON-RPC 2.0 server shared across
 * CLI stdio (blogarticle:mcp:serve) and authenticated Streamable HTTP (/blog/mcp/endpoint).
 */
class Server
{
    public const SERVER_NAME = 'forma-editorial-studio-magento';
    public const SERVER_VERSION = '2.35.0';

    private const MAX_SKUS = 8;
    private const MAX_LIST_LIMIT = 50;

    public function __construct(
        private Settings $settings,
        private ?EditorialSettings $editorialSettings = null,
        private ?PostRepositoryInterface $postRepository = null,
        private ?PostCollectionFactory $postCollectionFactory = null,
        private ?PostFilter $postFilter = null,
        private ?PostFactory $postFactory = null,
        private ?PostWriter $postWriter = null,
        private ?UrlKeyGenerator $urlKeyGenerator = null,
        private ?PostProductLink $postProductLink = null,
        private ?CatalogSnapshot $catalogSnapshot = null,
        private ?HealthReport $healthReport = null,
        private ?AnalyticsCounters $analyticsCounters = null,
        private ?StateRepository $stateRepository = null,
        private ?WireframeParser $wireframeParser = null,
        private ?WireframeCompiler $wireframeCompiler = null,
        private ?StudioOrchestrator $studioOrchestrator = null,
        private ?StoreManagerInterface $storeManager = null
    ) {
    }

    /**
     * Decode a raw JSON-RPC 2.0 string, dispatch it, and return encoded JSON or null for notifications.
     *
     * @param array<string, mixed> $context
     */
    public function handleJson(string $rawBody, array $context = []): ?string
    {
        try {
            $request = Protocol::decodeRequest($rawBody);
        } catch (\InvalidArgumentException $error) {
            $code = in_array($error->getCode(), [Protocol::PARSE_ERROR, Protocol::INVALID_REQUEST], true)
                ? $error->getCode()
                : Protocol::INVALID_REQUEST;

            return Protocol::encode(Protocol::error(null, $code, $error->getMessage()));
        }

        $response = $this->handlePayload($request, $context);
        if ($response === null) {
            return null;
        }

        return Protocol::encode($response);
    }

    /**
     * Dispatch a decoded JSON-RPC 2.0 payload array. Returns null for notifications (no id).
     *
     * @param array<string, mixed> $request
     * @param array<string, mixed> $context
     * @return array<string, mixed>|null
     */
    public function handlePayload(array $request, array $context = []): ?array
    {
        $hasId = array_key_exists('id', $request);
        $id = $hasId && Protocol::isValidId($request['id']) ? $request['id'] : null;

        if (($request['jsonrpc'] ?? null) !== '2.0'
            || !isset($request['method'])
            || !is_string($request['method'])
            || trim($request['method']) === ''
        ) {
            return Protocol::error($id, Protocol::INVALID_REQUEST, 'Invalid JSON-RPC 2.0 request object.');
        }

        $method = trim($request['method']);
        $params = $request['params'] ?? [];
        if ($params !== null && !is_array($params)) {
            return Protocol::error($id, Protocol::INVALID_PARAMS, 'JSON-RPC params must be an object or array.');
        }
        $params = is_array($params) ? $params : [];

        if (!$hasId) {
            // Notifications (e.g. notifications/initialized) must not produce a JSON-RPC response.
            return null;
        }

        try {
            return match ($method) {
                'initialize' => Protocol::success($id, $this->handleInitialize($params)),
                'ping' => Protocol::success($id, []),
                'tools/list' => Protocol::success($id, ['tools' => $this->listTools($context)]),
                'tools/call' => $this->handleToolCall($id, $params, $context),
                'resources/list' => Protocol::success($id, ['resources' => $this->listResources()]),
                'resources/templates/list' => Protocol::success($id, ['resourceTemplates' => $this->listResourceTemplates()]),
                'resources/read' => $this->handleResourceRead($id, $params, $context),
                'prompts/list' => Protocol::success($id, ['prompts' => $this->listPrompts()]),
                'prompts/get' => $this->handlePromptGet($id, $params),
                default => Protocol::error($id, Protocol::METHOD_NOT_FOUND, sprintf('Unknown MCP method "%s".', $method)),
            };
        } catch (\InvalidArgumentException $error) {
            return Protocol::error($id, Protocol::INVALID_PARAMS, $error->getMessage());
        } catch (\Throwable) {
            return Protocol::error($id, Protocol::INTERNAL_ERROR, 'Internal MCP server error.');
        }
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function handleInitialize(array $params): array
    {
        $requested = is_string($params['protocolVersion'] ?? null) ? trim($params['protocolVersion']) : null;

        return [
            'protocolVersion' => Protocol::negotiateVersion($requested),
            'capabilities' => [
                'tools' => ['listChanged' => false],
                'resources' => ['subscribe' => false, 'listChanged' => false],
                'prompts' => ['listChanged' => false],
            ],
            'serverInfo' => [
                'name' => self::SERVER_NAME,
                'version' => self::SERVER_VERSION,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $context
     * @return list<array<string, mixed>>
     */
    private function listTools(array $context): array
    {
        $tools = [
            [
                'name' => 'blog_list_posts',
                'description' => 'List blog posts with pagination, status filtering, and keyword search.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'page' => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                        'page_size' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LIST_LIMIT, 'default' => 10],
                        'search' => ['type' => 'string'],
                        'status' => ['type' => 'string', 'enum' => ['all', 'enabled', 'disabled'], 'default' => 'all'],
                        'store_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
                'annotations' => ['readOnlyHint' => true],
            ],
            [
                'name' => 'blog_get_post',
                'description' => 'Read a single blog post by post_id or url_key.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'post_id' => ['type' => 'integer', 'minimum' => 1],
                        'url_key' => ['type' => 'string'],
                        'include_drafts' => ['type' => 'boolean', 'default' => true],
                    ],
                ],
                'annotations' => ['readOnlyHint' => true],
            ],
            [
                'name' => 'blog_get_catalog_snapshot',
                'description' => 'Resolve up to 8 Magento catalog SKUs for a store view with availability and guest price.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['skus'],
                    'properties' => [
                        'skus' => [
                            'type' => 'array',
                            'items' => ['type' => 'string'],
                            'minItems' => 1,
                            'maxItems' => self::MAX_SKUS,
                        ],
                        'store_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
                'annotations' => ['readOnlyHint' => true],
            ],
            [
                'name' => 'blog_get_content_health',
                'description' => 'Query content health issues (catalog link state, price mismatch, staleness, indexing) for a store.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'store_id' => ['type' => 'integer', 'minimum' => 1],
                        'page' => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                        'days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 3650, 'default' => 180],
                        'sku' => ['type' => 'string'],
                    ],
                ],
                'annotations' => ['readOnlyHint' => true],
            ],
            [
                'name' => 'blog_get_commerce_analytics',
                'description' => 'Read aggregated post-to-product commerce analytics (impressions, clicks, carts, orders).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'store_id' => ['type' => 'integer', 'minimum' => 1],
                        'days' => ['type' => 'integer', 'enum' => [7, 30, 90], 'default' => 30],
                    ],
                ],
                'annotations' => ['readOnlyHint' => true],
            ],
            [
                'name' => 'blog_studio_get_state',
                'description' => 'Load structured AI Studio state for a post, or reverse-parse its HTML into wireframe blocks.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['post_id'],
                    'properties' => [
                        'post_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
                'annotations' => ['readOnlyHint' => true],
            ],
            [
                'name' => 'blog_studio_compile_wireframe',
                'description' => 'Deterministically compile Studio wireframe JSON into safe allow-list storefront HTML.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['wireframe'],
                    'properties' => [
                        'wireframe' => ['type' => 'object'],
                    ],
                ],
                'annotations' => ['readOnlyHint' => true],
            ],
        ];

        if ($this->canUseAgentTools($context)) {
            $tools[] = [
                'name' => 'blog_studio_run_agent',
                'description' => 'Run an AI Studio specialist agent (strategist, md, copywriter, designer) using BYOK credentials.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['agent'],
                    'properties' => [
                        'agent' => ['type' => 'string', 'enum' => ['strategist', 'md', 'copywriter', 'designer']],
                        'stage' => ['type' => 'string'],
                        'action' => ['type' => 'string'],
                        'post_id' => ['type' => 'integer', 'minimum' => 0],
                        'store_id' => ['type' => 'integer', 'minimum' => 1],
                        'language' => ['type' => 'string'],
                        'instruction' => ['type' => 'string'],
                        'product_skus' => ['type' => 'string'],
                        'state' => ['type' => 'object'],
                    ],
                ],
                'annotations' => ['readOnlyHint' => true],
            ];
        }

        if ($this->canWriteDrafts($context)) {
            $tools[] = [
                'name' => 'blog_save_draft',
                'description' => 'Create or update a DRAFT-ONLY blog post (always forces is_active = 0; never publishes live).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['title'],
                    'properties' => [
                        'post_id' => ['type' => 'integer', 'minimum' => 1],
                        'title' => ['type' => 'string'],
                        'content' => ['type' => 'string'],
                        'wireframe' => ['type' => 'object'],
                        'url_key' => ['type' => 'string'],
                        'author' => ['type' => 'string'],
                        'excerpt' => ['type' => 'string'],
                        'meta_title' => ['type' => 'string'],
                        'meta_description' => ['type' => 'string'],
                        'store_id' => ['type' => 'integer', 'minimum' => 0],
                        'category_id' => ['type' => 'integer', 'minimum' => 1],
                        'tag_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
                        'product_skus' => ['type' => 'string'],
                        'studio_state' => ['type' => 'object'],
                    ],
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false],
            ];
        }

        return $tools;
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function handleToolCall(mixed $id, array $params, array $context): array
    {
        $name = is_string($params['name'] ?? null) ? trim($params['name']) : '';
        if ($name === '') {
            return Protocol::error($id, Protocol::INVALID_PARAMS, 'Missing required tool name.');
        }

        $arguments = $params['arguments'] ?? [];
        if ($arguments !== null && !is_array($arguments)) {
            return Protocol::error($id, Protocol::INVALID_PARAMS, 'Tool arguments must be a JSON object.');
        }
        $arguments = is_array($arguments) ? $arguments : [];

        if ($name === 'blog_studio_run_agent' && !$this->canUseAgentTools($context)) {
            return Protocol::error(
                $id,
                Protocol::INVALID_PARAMS,
                'Tool "blog_studio_run_agent" is disabled or AI Studio BYOK is not configured.'
            );
        }

        if ($name === 'blog_save_draft' && !$this->canWriteDrafts($context)) {
            return Protocol::error(
                $id,
                Protocol::INVALID_PARAMS,
                'Tool "blog_save_draft" is disabled in MCP settings.'
            );
        }

        try {
            $result = match ($name) {
                'blog_list_posts' => $this->toolListPosts($arguments, $context),
                'blog_get_post' => $this->toolGetPost($arguments),
                'blog_get_catalog_snapshot' => $this->toolGetCatalogSnapshot($arguments, $context),
                'blog_get_content_health' => $this->toolGetContentHealth($arguments, $context),
                'blog_get_commerce_analytics' => $this->toolGetCommerceAnalytics($arguments, $context),
                'blog_studio_get_state' => $this->toolStudioGetState($arguments),
                'blog_studio_compile_wireframe' => $this->toolStudioCompileWireframe($arguments),
                'blog_studio_run_agent' => $this->toolStudioRunAgent($arguments, $context),
                'blog_save_draft' => $this->toolSaveDraft($arguments, $context),
                default => null,
            };

            if ($result === null) {
                return Protocol::error($id, Protocol::INVALID_PARAMS, sprintf('Unknown MCP tool "%s".', $name));
            }

            return Protocol::success($id, Protocol::toolResult($result, false));
        } catch (\InvalidArgumentException|\Magento\Framework\Exception\LocalizedException|\Magento\Framework\Exception\NoSuchEntityException $error) {
            return Protocol::success($id, Protocol::toolResult(['error' => $error->getMessage()], true));
        } catch (\RuntimeException $error) {
            return Protocol::success($id, Protocol::toolResult(['error' => $error->getMessage()], true));
        }
    }

    /**
     * @param array<string, mixed> $args
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function toolListPosts(array $args, array $context): array
    {
        $page = max(1, (int) ($args['page'] ?? 1));
        $pageSize = max(1, min(self::MAX_LIST_LIMIT, (int) ($args['page_size'] ?? 10)));
        $search = is_string($args['search'] ?? null) ? trim($args['search']) : '';
        $status = strtolower(trim((string) ($args['status'] ?? 'all')));
        if (!in_array($status, ['all', 'enabled', 'disabled'], true)) {
            throw new \InvalidArgumentException('status must be one of: all, enabled, disabled.');
        }
        $storeId = isset($args['store_id']) && is_numeric($args['store_id']) ? (int) $args['store_id'] : null;

        if ($this->postCollectionFactory !== null) {
            $collection = $this->postCollectionFactory->create();
            if ($status === 'enabled') {
                $collection->addFieldToFilter('is_active', 1);
            } elseif ($status === 'disabled') {
                $collection->addFieldToFilter('is_active', 0);
            }
            if ($search !== '') {
                if ($this->postFilter !== null) {
                    $this->postFilter->applySearch($collection, $search);
                } else {
                    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
                    $collection->addFieldToFilter(
                        ['title', 'url_key', 'content', 'author'],
                        [['like' => $like], ['like' => $like], ['like' => $like], ['like' => $like]]
                    );
                }
            }
            if ($storeId !== null && $storeId > 0 && $this->postFilter !== null) {
                $this->postFilter->applyStoreId($collection, $storeId);
            }
            $total = method_exists($collection, 'getSize') ? (int) $collection->getSize() : count($collection);
            if (method_exists($collection, 'setOrder')) {
                $collection->setOrder('post_id', 'DESC');
            }
            if (method_exists($collection, 'setPageSize')) {
                $collection->setPageSize($pageSize);
            }
            if (method_exists($collection, 'setCurPage')) {
                $collection->setCurPage($page);
            }

            $items = [];
            foreach ($collection as $post) {
                $items[] = $this->serializePostSummary($post);
            }

            return [
                'total' => $total,
                'page' => $page,
                'page_size' => $pageSize,
                'items' => $items,
            ];
        }

        if ($this->postRepository !== null) {
            $posts = $this->postRepository->getList($page, $pageSize, $search !== '' ? $search : null);
            $total = (int) $this->postRepository->getListTotalCount($search !== '' ? $search : null);
            $items = [];
            foreach ($posts as $post) {
                $items[] = $this->serializePostSummary($post);
            }
            return [
                'total' => $total,
                'page' => $page,
                'page_size' => $pageSize,
                'items' => $items,
            ];
        }

        throw new \RuntimeException('Post listing service is unavailable.');
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function toolGetPost(array $args): array
    {
        $postId = isset($args['post_id']) && is_numeric($args['post_id']) ? (int) $args['post_id'] : 0;
        $urlKey = is_string($args['url_key'] ?? null) ? trim($args['url_key']) : '';
        $includeDrafts = array_key_exists('include_drafts', $args) ? (bool) $args['include_drafts'] : true;

        if ($postId <= 0 && $urlKey === '') {
            throw new \InvalidArgumentException('Provide either post_id or url_key.');
        }

        if ($this->postRepository !== null) {
            $post = $postId > 0
                ? $this->postRepository->getById($postId, !$includeDrafts)
                : $this->postRepository->getByUrlKey($urlKey, !$includeDrafts);

            return $this->serializePostDetail($post);
        }

        if ($this->postFactory !== null) {
            $post = $this->postFactory->create();
            if ($postId > 0) {
                $post->load($postId);
            } else {
                $post->load($urlKey, 'url_key');
            }
            if (!$post->getId() || (!$includeDrafts && !(int) $post->getIsActive())) {
                throw new \InvalidArgumentException('Post not found.');
            }
            return $this->serializePostDetail($post);
        }

        throw new \RuntimeException('Post repository is unavailable.');
    }

    /**
     * @param array<string, mixed> $args
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function toolGetCatalogSnapshot(array $args, array $context): array
    {
        if ($this->postProductLink === null || $this->catalogSnapshot === null) {
            throw new \RuntimeException('Catalog snapshot service is unavailable.');
        }

        $skus = $this->normalizeSkuList($args['skus'] ?? null);
        if ($skus === []) {
            throw new \InvalidArgumentException('At least one SKU is required.');
        }
        if (count($skus) > self::MAX_SKUS) {
            throw new \InvalidArgumentException(sprintf('A maximum of %d SKUs is allowed per snapshot.', self::MAX_SKUS));
        }

        $storeId = $this->resolveStoreId($args['store_id'] ?? null, $context);
        $tokens = array_map(static fn (string $sku): string => PostProductLink::skuToken($sku), $skus);
        $productIds = $this->postProductLink->resolveProductIds(implode(' ', $tokens));
        $snapshot = $this->catalogSnapshot->load($productIds, $storeId);

        return [
            'store_id' => $storeId,
            'skus' => $skus,
            'products' => array_values($snapshot),
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function toolGetContentHealth(array $args, array $context): array
    {
        if ($this->healthReport === null) {
            throw new \RuntimeException('Content health report service is unavailable.');
        }

        $storeId = $this->resolveStoreId($args['store_id'] ?? null, $context);
        $page = max(1, (int) ($args['page'] ?? 1));
        $days = max(1, min(3650, (int) ($args['days'] ?? 180)));
        $sku = is_string($args['sku'] ?? null) ? trim($args['sku']) : '';

        return $this->healthReport->page($storeId, $page, $days, $sku);
    }

    /**
     * @param array<string, mixed> $args
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function toolGetCommerceAnalytics(array $args, array $context): array
    {
        if ($this->analyticsCounters === null) {
            throw new \RuntimeException('Commerce analytics service is unavailable.');
        }

        $storeId = $this->resolveStoreId($args['store_id'] ?? null, $context);
        $days = (int) ($args['days'] ?? 30);
        if (!in_array($days, [7, 30, 90], true)) {
            throw new \InvalidArgumentException('days must be one of: 7, 30, 90.');
        }

        return [
            'store_id' => $storeId,
            'days' => $days,
            'rows' => $this->analyticsCounters->report($storeId, $days),
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function toolStudioGetState(array $args): array
    {
        $postId = isset($args['post_id']) && is_numeric($args['post_id']) ? (int) $args['post_id'] : 0;
        if ($postId <= 0) {
            throw new \InvalidArgumentException('A positive post_id is required.');
        }

        if ($this->stateRepository !== null) {
            $saved = $this->stateRepository->load($postId);
            if (is_array($saved) && $saved !== []) {
                return [
                    'post_id' => $postId,
                    'source' => 'studio_state',
                    'state' => $saved,
                ];
            }
        }

        $post = $this->toolGetPost(['post_id' => $postId, 'include_drafts' => true]);
        $parser = $this->wireframeParser ?? new WireframeParser();
        $parsed = $parser->parseHtml((string) ($post['content'] ?? ''), (string) ($post['title'] ?? ''));

        return [
            'post_id' => $postId,
            'source' => 'parsed_html',
            'state' => [
                'post_id' => $postId,
                'brief' => [],
                'sitemap' => $parsed['sitemap'],
                'wireframe' => $parsed['wireframe'],
                'design_preset' => DesignPresets::DEFAULT_PRESET,
                'design_tokens' => [],
                'agent_runs' => [],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function toolStudioCompileWireframe(array $args): array
    {
        $wireframe = $args['wireframe'] ?? (isset($args['blocks']) ? ['blocks' => $args['blocks']] : null);
        if (!is_array($wireframe)) {
            throw new \InvalidArgumentException('wireframe object with blocks array is required.');
        }

        $compiler = $this->wireframeCompiler ?? new WireframeCompiler();
        $normalized = WireframeCompiler::normalizeWireframe($wireframe);
        $html = $compiler->compile($normalized);

        return [
            'html' => $html,
            'block_count' => count($normalized['blocks']),
            'has_product_slot' => str_contains($html, '[blog-products]'),
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function toolStudioRunAgent(array $args, array $context): array
    {
        if ($this->studioOrchestrator === null) {
            throw new \RuntimeException('Studio agent orchestrator is unavailable.');
        }

        $agent = strtolower(trim((string) ($args['agent'] ?? '')));
        if (!in_array($agent, ['strategist', 'md', 'copywriter', 'designer'], true)) {
            throw new \InvalidArgumentException('agent must be one of: strategist, md, copywriter, designer.');
        }

        $defaultStage = match ($agent) {
            'strategist' => 'brief',
            'designer' => 'design',
            default => 'wireframe',
        };

        $payload = $args;
        if (is_array($args['state'] ?? null)) {
            foreach (['brief', 'sitemap', 'wireframe', 'design_preset', 'design_tokens'] as $stateKey) {
                if (!array_key_exists($stateKey, $payload) && array_key_exists($stateKey, $args['state'])) {
                    $payload[$stateKey] = $args['state'][$stateKey];
                }
            }
        }
        $payload['agent'] = $agent;
        $payload['stage'] = is_string($args['stage'] ?? null) && trim($args['stage']) !== ''
            ? strtolower(trim($args['stage']))
            : $defaultStage;
        $payload['store_id'] = $this->resolveStoreId($args['store_id'] ?? null, $context);
        $payload['website_id'] = $this->contextWebsiteId($context);
        $payload['confirm'] = '1';

        return $this->studioOrchestrator->run($payload);
    }

    /**
     * Draft-only post creation/update. ALWAYS enforces is_active = 0 and refuses to overwrite live posts.
     *
     * @param array<string, mixed> $args
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function toolSaveDraft(array $args, array $context): array
    {
        if ($this->postFactory === null || $this->postWriter === null) {
            throw new \RuntimeException('Draft persistence services are unavailable.');
        }

        $title = is_string($args['title'] ?? null) ? trim($args['title']) : '';
        if ($title === '') {
            throw new \InvalidArgumentException('title is required.');
        }

        $content = is_string($args['content'] ?? null) ? trim($args['content']) : '';
        if ($content === '' && is_array($args['wireframe'] ?? null)) {
            $compiler = $this->wireframeCompiler ?? new WireframeCompiler();
            $content = $compiler->compile(WireframeCompiler::normalizeWireframe($args['wireframe']));
        }
        if ($content === '') {
            throw new \InvalidArgumentException('Either content or wireframe is required.');
        }

        $postId = isset($args['post_id']) && is_numeric($args['post_id']) ? (int) $args['post_id'] : 0;
        $post = $this->postFactory->create();
        if ($postId > 0) {
            $post->load($postId);
            if (!$post->getId()) {
                throw new \InvalidArgumentException(sprintf('Draft post #%d does not exist.', $postId));
            }
            if ((int) $post->getIsActive() !== 0) {
                throw new \InvalidArgumentException(
                    'Cannot modify an active/published post via blog_save_draft. Create a new draft or edit in Admin.'
                );
            }
        }

        $rawUrlKey = is_string($args['url_key'] ?? null) ? trim($args['url_key']) : '';
        $urlSource = $rawUrlKey !== '' ? $rawUrlKey : $title;
        if ($this->urlKeyGenerator !== null) {
            $urlKey = $this->urlKeyGenerator->generate($urlSource, $post->getId() ? (int) $post->getId() : null);
        } else {
            $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $urlSource) ?? '', '-'));
            $urlKey = $slug !== '' ? $slug : 'draft-post';
        }

        $post->setTitle($title);
        $post->setContent($content);
        $post->setUrlKey($urlKey);
        // Hard safety invariant: MCP blog_save_draft NEVER publishes a live post.
        $post->setIsActive(0);

        if (array_key_exists('author', $args) && is_string($args['author'])) {
            $post->setAuthor(trim($args['author']) ?: null);
        }
        if (array_key_exists('excerpt', $args) && is_string($args['excerpt'])) {
            $post->setExcerpt(trim($args['excerpt']) ?: null);
        }
        if (array_key_exists('meta_title', $args) && is_string($args['meta_title'])) {
            $post->setMetaTitle(trim($args['meta_title']) ?: null);
        }
        if (array_key_exists('meta_description', $args) && is_string($args['meta_description'])) {
            $post->setMetaDescription(trim($args['meta_description']) ?: null);
        }
        if (array_key_exists('category_id', $args) && is_numeric($args['category_id'])) {
            $catId = (int) $args['category_id'];
            $post->setCategoryId($catId > 0 ? $catId : null);
        }
        if (array_key_exists('store_id', $args) && is_numeric($args['store_id'])) {
            $sid = (int) $args['store_id'];
            $post->setStoreId($sid > 0 ? $sid : null);
        }

        $tagIds = [];
        if (is_array($args['tag_ids'] ?? null)) {
            foreach ($args['tag_ids'] as $tagId) {
                $tid = (int) $tagId;
                if ($tid > 0) {
                    $tagIds[] = $tid;
                }
            }
            $tagIds = array_values(array_unique($tagIds));
        }

        $productIds = null;
        if (array_key_exists('product_skus', $args) && $this->postProductLink !== null) {
            if (!is_string($args['product_skus'])) {
                throw new \InvalidArgumentException('product_skus must be a string of SKUs.');
            }
            $skuText = trim($args['product_skus']);
            $productIds = $skuText === '' ? [] : $this->postProductLink->resolveProductIds($skuText);
        }

        $this->postWriter->save($post, $tagIds, $productIds);

        $savedId = (int) $post->getId();
        if ($savedId > 0 && $this->stateRepository !== null && is_array($args['studio_state'] ?? null)) {
            $this->stateRepository->save($savedId, $args['studio_state']);
        }

        return [
            'saved' => true,
            'post_id' => $savedId,
            'url_key' => (string) $post->getUrlKey(),
            'is_active' => 0,
            'status' => 'draft',
        ];
    }

    /**
     * @return list<array<string, string>>
     */
    private function listResources(): array
    {
        return [
            [
                'uri' => 'blog://posts',
                'name' => 'Blog Posts',
                'description' => 'Latest Magento blog posts (titles, URL keys, status, dates).',
                'mimeType' => 'application/json',
            ],
            [
                'uri' => 'blog://health',
                'name' => 'Content Health Report',
                'description' => 'Catalog availability, price accuracy, and freshness audit across published posts.',
                'mimeType' => 'application/json',
            ],
            [
                'uri' => 'blog://studio/{post_id}',
                'name' => 'AI Studio State',
                'description' => 'Structured Studio state (brief, sitemap, wireframe, design preset) for a post ID.',
                'mimeType' => 'application/json',
            ],
            [
                'uri' => 'blog://presets',
                'name' => 'Forma Editorial Design Presets',
                'description' => 'Available Forma typography and palette presets aligned with blogarticle-base.css.',
                'mimeType' => 'application/json',
            ],
        ];
    }

    /**
     * @return list<array<string, string>>
     */
    private function listResourceTemplates(): array
    {
        return [
            [
                'uriTemplate' => 'blog://studio/{post_id}',
                'name' => 'AI Studio State by Post ID',
                'description' => 'Structured Studio brief, sitemap, wireframe, and design tokens for a specific post.',
                'mimeType' => 'application/json',
            ],
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function handleResourceRead(mixed $id, array $params, array $context): array
    {
        $uri = is_string($params['uri'] ?? null) ? trim($params['uri']) : '';
        if ($uri === '') {
            return Protocol::error($id, Protocol::INVALID_PARAMS, 'Missing resource uri.');
        }

        if ($uri === 'blog://posts') {
            $data = $this->toolListPosts(['page' => 1, 'page_size' => 20], $context);
        } elseif ($uri === 'blog://health') {
            $data = $this->toolGetContentHealth(['page' => 1, 'days' => 180], $context);
        } elseif ($uri === 'blog://presets') {
            $data = ['presets' => DesignPresets::all()];
        } elseif (preg_match('#^blog://studio/([1-9][0-9]*)$#D', $uri, $matches)) {
            $data = $this->toolStudioGetState(['post_id' => (int) $matches[1]]);
        } else {
            return Protocol::error($id, Protocol::INVALID_PARAMS, sprintf('Unknown MCP resource URI "%s".', $uri));
        }

        return Protocol::success($id, [
            'contents' => [
                [
                    'uri' => $uri,
                    'mimeType' => 'application/json',
                    'text' => json_encode(
                        $data,
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
                    ),
                ],
            ],
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listPrompts(): array
    {
        return [
            [
                'name' => 'buying-guide-brief',
                'description' => 'Create a structured Strategist brief and H2/H3 sitemap for a shoppable buying guide.',
                'arguments' => [
                    ['name' => 'topic', 'description' => 'Target buying guide topic', 'required' => true],
                    ['name' => 'skus', 'description' => 'Optional comma-separated catalog SKUs to ground', 'required' => false],
                    ['name' => 'language', 'description' => 'Output language (default English)', 'required' => false],
                ],
            ],
            [
                'name' => 'md-catalog-audit',
                'description' => 'Audit linked Magento catalog SKUs, stock, visibility, and price claims for a blog post.',
                'arguments' => [
                    ['name' => 'post_id', 'description' => 'Magento blog post ID', 'required' => true],
                    ['name' => 'store_id', 'description' => 'Store view ID', 'required' => false],
                ],
            ],
            [
                'name' => 'copywriter-rewrite',
                'description' => 'Rewrite wireframe sections into clear, answer-first editorial copy without inventing catalog facts.',
                'arguments' => [
                    ['name' => 'post_id', 'description' => 'Magento blog post ID', 'required' => true],
                    ['name' => 'language', 'description' => 'Target language', 'required' => false],
                    ['name' => 'tone', 'description' => 'Desired editorial voice', 'required' => false],
                ],
            ],
            [
                'name' => 'designer-polish',
                'description' => 'Select a Forma design preset and polish section pacing, callouts, and [blog-products] slot placement.',
                'arguments' => [
                    ['name' => 'post_id', 'description' => 'Magento blog post ID', 'required' => true],
                    ['name' => 'preset', 'description' => 'Optional Forma preset ID (forma, warm-linen, crisp-commerce, minimal-mono)', 'required' => false],
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function handlePromptGet(mixed $id, array $params): array
    {
        $name = is_string($params['name'] ?? null) ? trim($params['name']) : '';
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        $textArg = static fn (string $key, string $default = ''): string => is_scalar($args[$key] ?? null)
            ? trim((string) $args[$key])
            : $default;

        $prompt = match ($name) {
            'buying-guide-brief' => [
                'description' => 'Strategist brief and sitemap template for a Magento buying guide.',
                'messages' => [[
                    'role' => 'user',
                    'content' => [
                        'type' => 'text',
                        'text' => sprintf(
                            "Draft an answer-first buying guide brief and H2/H3 sitemap in %s for topic: %s.\n"
                            . "Linked catalog SKUs to verify via blog_get_catalog_snapshot: %s.\n"
                            . "Include a single product_cards_slot ([blog-products]) and never invent prices or stock.",
                            $textArg('language', 'English') ?: 'English',
                            $textArg('topic', '(specify topic)') ?: '(specify topic)',
                            $textArg('skus', '(none specified)') ?: '(none specified)'
                        ),
                    ],
                ]],
            ],
            'md-catalog-audit' => [
                'description' => 'Merchandiser catalog snapshot and content health audit prompt.',
                'messages' => [[
                    'role' => 'user',
                    'content' => [
                        'type' => 'text',
                        'text' => sprintf(
                            "Inspect blog post #%s (store_id=%s) using blog_get_post, blog_get_content_health, and blog_get_catalog_snapshot.\n"
                            . "Flag missing, disabled, out-of-stock, or price-mismatched SKUs and recommend grounded catalog placements.",
                            $textArg('post_id', '0') ?: '0',
                            $textArg('store_id', '1') ?: '1'
                        ),
                    ],
                ]],
            ],
            'copywriter-rewrite' => [
                'description' => 'Copywriter rewrite prompt grounded in verified catalog facts.',
                'messages' => [[
                    'role' => 'user',
                    'content' => [
                        'type' => 'text',
                        'text' => sprintf(
                            "Load Studio state for post #%s via blog_studio_get_state and rewrite sections in %s (tone: %s).\n"
                            . "Keep claims atomic, lead with direct answers, preserve [blog-products] slot, and compile with blog_studio_compile_wireframe.",
                            $textArg('post_id', '0') ?: '0',
                            $textArg('language', 'English') ?: 'English',
                            $textArg('tone', 'clear editorial') ?: 'clear editorial'
                        ),
                    ],
                ]],
            ],
            'designer-polish' => [
                'description' => 'Designer polish prompt for Forma presets and wireframe structure.',
                'messages' => [[
                    'role' => 'user',
                    'content' => [
                        'type' => 'text',
                        'text' => sprintf(
                            "Read blog://presets and blog://studio/%s. Recommend the best Forma preset (requested: %s), "
                            . "check heading hierarchy (h2-h4), FAQ scannability, and single [blog-products] placement, then validate via blog_studio_compile_wireframe.",
                            $textArg('post_id', '0') ?: '0',
                            $textArg('preset', 'auto') ?: 'auto'
                        ),
                    ],
                ]],
            ],
            default => null,
        };

        if ($prompt === null) {
            return Protocol::error($id, Protocol::INVALID_PARAMS, sprintf('Unknown MCP prompt "%s".', $name));
        }

        return Protocol::success($id, $prompt);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function canUseAgentTools(array $context): bool
    {
        $websiteId = $this->contextWebsiteId($context);
        if (!$this->settings->allowAgentTools($websiteId)) {
            return false;
        }
        if ($this->editorialSettings === null) {
            return false;
        }

        return $this->editorialSettings->enabled($websiteId);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function canWriteDrafts(array $context): bool
    {
        if (array_key_exists('allow_draft_writes', $context) && $context['allow_draft_writes'] === true) {
            return true;
        }

        return $this->settings->allowDraftWrites($this->contextWebsiteId($context));
    }

    /**
     * @param array<string, mixed> $context
     */
    private function contextWebsiteId(array $context): ?int
    {
        if (isset($context['website_id']) && is_numeric($context['website_id'])) {
            $id = (int) $context['website_id'];
            return $id > 0 ? $id : null;
        }

        return null;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function resolveStoreId(mixed $requested, array $context): int
    {
        if ($requested !== null && $requested !== '') {
            $id = filter_var($requested, FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) {
                throw new \InvalidArgumentException('store_id must be a positive integer.');
            }
            return (int) $id;
        }

        if (isset($context['store_id']) && is_numeric($context['store_id']) && (int) $context['store_id'] > 0) {
            return (int) $context['store_id'];
        }

        if ($this->storeManager !== null && method_exists($this->storeManager, 'getDefaultStoreView')) {
            try {
                $store = $this->storeManager->getDefaultStoreView();
                if (is_object($store) && method_exists($store, 'getId') && (int) $store->getId() > 0) {
                    return (int) $store->getId();
                }
            } catch (\Throwable) {
                // Fall back to default store ID 1 below.
            }
        }

        return 1;
    }

    /**
     * @return list<string>
     */
    private function normalizeSkuList(mixed $raw): array
    {
        if (is_string($raw)) {
            $items = preg_split('/[\s,;]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        } elseif (is_array($raw)) {
            $items = $raw;
        } else {
            return [];
        }

        $skus = [];
        foreach ($items as $item) {
            if (!is_string($item) && !is_int($item)) {
                continue;
            }
            $sku = trim((string) $item);
            if ($sku === '' || preg_match('/[\x00-\x1f\x7f]/', $sku)) {
                continue;
            }
            $skus[$sku] = $sku;
        }

        return array_values($skus);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializePostSummary(object $post): array
    {
        if ($post instanceof PostInterface) {
            return [
                'post_id' => (int) $post->getPostId(),
                'title' => (string) $post->getTitle(),
                'url_key' => (string) $post->getUrlKey(),
                'author' => $post->getAuthor(),
                'is_active' => (int) $post->getIsActive(),
                'store_id' => $post->getStoreId(),
                'published_at' => $post->getPublishedAt(),
                'update_time' => $post->getUpdateTime(),
                'excerpt' => $post->getExcerpt(),
            ];
        }

        return [
            'post_id' => (int) $post->getId(),
            'title' => (string) $post->getTitle(),
            'url_key' => (string) $post->getUrlKey(),
            'author' => $post->getAuthor() ? (string) $post->getAuthor() : null,
            'is_active' => (int) $post->getIsActive(),
            'store_id' => $post->getStoreId() ? (int) $post->getStoreId() : null,
            'published_at' => $post->getPublishedAt() ? (string) $post->getPublishedAt() : null,
            'update_time' => $post->getUpdateTime() ? (string) $post->getUpdateTime() : null,
            'excerpt' => $post->getExcerpt() ? (string) $post->getExcerpt() : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializePostDetail(object $post): array
    {
        if ($post instanceof PostInterface) {
            return [
                'post_id' => (int) $post->getPostId(),
                'title' => (string) $post->getTitle(),
                'url_key' => (string) $post->getUrlKey(),
                'author' => $post->getAuthor(),
                'excerpt' => $post->getExcerpt(),
                'content' => (string) $post->getContent(),
                'featured_image' => $post->getFeaturedImage(),
                'meta_title' => $post->getMetaTitle(),
                'meta_description' => $post->getMetaDescription(),
                'meta_robots' => $post->getMetaRobots(),
                'is_active' => (int) $post->getIsActive(),
                'category_id' => $post->getCategoryId(),
                'store_id' => $post->getStoreId(),
                'tag_ids' => $post->getTagIds() ?? [],
                'product_ids' => $post->getProductIds() ?? [],
                'creation_time' => $post->getCreationTime(),
                'update_time' => $post->getUpdateTime(),
                'published_at' => $post->getPublishedAt(),
            ];
        }

        /** @var Post $post */
        return [
            'post_id' => (int) $post->getId(),
            'title' => (string) $post->getTitle(),
            'url_key' => (string) $post->getUrlKey(),
            'author' => $post->getAuthor() ? (string) $post->getAuthor() : null,
            'excerpt' => $post->getExcerpt() ? (string) $post->getExcerpt() : null,
            'content' => (string) $post->getContent(),
            'featured_image' => $post->getFeaturedImage() ? (string) $post->getFeaturedImage() : null,
            'meta_title' => $post->getMetaTitle() ? (string) $post->getMetaTitle() : null,
            'meta_description' => $post->getMetaDescription() ? (string) $post->getMetaDescription() : null,
            'meta_robots' => $post->getData('meta_robots') ? (string) $post->getData('meta_robots') : null,
            'is_active' => (int) $post->getIsActive(),
            'category_id' => $post->getCategoryId() ? (int) $post->getCategoryId() : null,
            'store_id' => $post->getStoreId() ? (int) $post->getStoreId() : null,
            'tag_ids' => [],
            'product_ids' => [],
            'creation_time' => $post->getCreationTime() ? (string) $post->getCreationTime() : null,
            'update_time' => $post->getUpdateTime() ? (string) $post->getUpdateTime() : null,
            'published_at' => $post->getPublishedAt() ? (string) $post->getPublishedAt() : null,
        ];
    }
}
