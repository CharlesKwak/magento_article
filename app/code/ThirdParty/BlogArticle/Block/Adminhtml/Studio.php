<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Registry;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\Editorial\Settings;
use ThirdParty\BlogArticle\Model\Editorial\Studio\DesignPresets;
use ThirdParty\BlogArticle\Model\Editorial\Studio\StateRepository;
use ThirdParty\BlogArticle\Model\Editorial\Studio\WireframeParser;
use ThirdParty\BlogArticle\Model\Mcp\ExternalServerRegistry;
use ThirdParty\BlogArticle\Model\Mcp\Settings as McpSettings;
use ThirdParty\BlogArticle\Model\Post;
use ThirdParty\BlogArticle\Model\PostFactory;

class Studio extends Template
{
    private ?Post $resolvedPost = null;
    private bool $postResolved = false;

    public function __construct(
        Context $context,
        private Registry $registry,
        private StoreManagerInterface $storeManager,
        private Settings $settings,
        private McpSettings $mcpSettings,
        private ExternalServerRegistry $mcpRegistry,
        private StateRepository $stateRepository,
        private WireframeParser $wireframeParser,
        private DesignPresets $designPresets,
        array $data = [],
        private ?PostFactory $postFactory = null
    ) {
        parent::__construct($context, $data);
    }

    public function isStudioVisible(): bool
    {
        return $this->_authorization->isAllowed('ThirdParty_BlogArticle::posts')
            && $this->settings->isStudioEnabled();
    }

    public function getCurrentPost(): ?Post
    {
        if ($this->postResolved) {
            return $this->resolvedPost;
        }
        $this->postResolved = true;

        $registered = $this->registry->registry('blogarticle_post');
        if ($registered instanceof Post) {
            $this->resolvedPost = $registered;
            return $this->resolvedPost;
        }

        $layout = $this->getLayout();
        if ($layout) {
            $editBlock = $layout->getBlock('blogarticle.post.edit');
            if ($editBlock && method_exists($editBlock, 'getPost')) {
                $candidate = $editBlock->getPost();
                if ($candidate instanceof Post) {
                    $this->resolvedPost = $candidate;
                    return $this->resolvedPost;
                }
            }
        }

        $postId = (int) $this->getRequest()->getParam('post_id');
        if ($postId > 0 && $this->postFactory !== null) {
            $post = $this->postFactory->create();
            $post->load($postId);
            if ($post->getId()) {
                $this->resolvedPost = $post;
            }
        }

        return $this->resolvedPost;
    }

    /**
     * @return array<string, mixed>
     */
    public function getBootstrapConfig(): array
    {
        $post = $this->getCurrentPost();
        $postId = $post && $post->getId() ? (int) $post->getId() : 0;

        $mcpStatus = $this->mcpSettings->statusSummary();
        $mcpStatus['external_servers'] = $this->mcpRegistry->listMasked();

        return [
            'postId' => $postId,
            'postTitle' => $post ? (string) $post->getTitle() : '',
            'endpoints' => [
                'patterns' => $this->getUrl('blogarticle/studio/patterns'),
                'runAgent' => $this->getUrl('blogarticle/studio/runagent'),
                'preview' => $this->getUrl('blogarticle/studio/preview'),
                'configure' => $this->getUrl('blogarticle/studio/configure'),
                'mcp' => $this->getUrl('blogarticle/studio/mcp'),
                'productSearch' => $this->_authorization->isAllowed('Magento_Catalog::products')
                    ? $this->getUrl('blogarticle/post/productsearch')
                    : '',
                'mcpPublicEndpoint' => $this->buildPublicMcpEndpoint(),
            ],
            'permissions' => [
                'canProposePatterns' => $this->_authorization->isAllowed('ThirdParty_BlogArticle::patterns')
                    && $this->_authorization->isAllowed('ThirdParty_BlogArticle::revisions')
                    && $this->_authorization->isAllowed('Magento_Catalog::products'),
                'canManagePatterns' => $this->_authorization->isAllowed('ThirdParty_BlogArticle::patterns'),
                'canRunAgents' => $this->_authorization->isAllowed('ThirdParty_BlogArticle::assistant')
                    && $this->_authorization->isAllowed('ThirdParty_BlogArticle::posts')
                    && $this->_authorization->isAllowed('Magento_Catalog::products'),
                'canConfigure' => $this->_authorization->isAllowed('ThirdParty_BlogArticle::config'),
                'canManageMcp' => $this->_authorization->isAllowed('ThirdParty_BlogArticle::config'),
            ],
            'stores' => $this->getActiveStores(),
            'providers' => $this->getProviderMetadata(),
            'aiStatus' => $this->settings->statusSummary(),
            'mcpStatus' => $mcpStatus,
            'presets' => array_values($this->designPresets::all()),
            'initialState' => $this->resolveInitialState($post),
            'formaCssUrls' => $this->getFormaCssUrls(),
        ];
    }

    public function getBootstrapConfigJson(): string
    {
        try {
            return json_encode(
                $this->getBootstrapConfig(),
                JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_HEX_TAG
                | JSON_HEX_APOS
                | JSON_HEX_AMP
                | JSON_HEX_QUOT
                | JSON_THROW_ON_ERROR
            );
        } catch (\Throwable) {
            return '{}';
        }
    }

    /**
     * @return array<int, array{id: int, code: string, name: string, label: string}>
     */
    private function getActiveStores(): array
    {
        $stores = [];
        foreach ($this->storeManager->getStores(false) as $store) {
            if ($store->isActive()) {
                $id = (int) $store->getId();
                $code = (string) $store->getCode();
                $name = (string) $store->getName();
                $stores[$id] = [
                    'id' => $id,
                    'code' => $code,
                    'name' => $name,
                    'label' => $name . ' (' . $code . ')',
                ];
            }
        }
        return $stores;
    }

    /**
     * @return array<string, array{label: string, defaultModels: list<string>, needsEndpoint: bool}>
     */
    private function getProviderMetadata(): array
    {
        return [
            'openai' => [
                'label' => (string) __('OpenAI (Responses API)'),
                'defaultModels' => ['gpt-4.1-mini', 'gpt-4.1', 'gpt-4o-mini'],
                'needsEndpoint' => false,
            ],
            'anthropic' => [
                'label' => (string) __('Anthropic Claude (Messages API)'),
                'defaultModels' => ['claude-sonnet-4-5', 'claude-haiku-4-5', 'claude-opus-4-1'],
                'needsEndpoint' => false,
            ],
            'gemini' => [
                'label' => (string) __('Google Gemini (GenerateContent API)'),
                'defaultModels' => ['gemini-2.5-flash', 'gemini-2.5-pro', 'gemini-2.0-flash'],
                'needsEndpoint' => false,
            ],
            'openai_compatible' => [
                'label' => (string) __('OpenAI-Compatible (Custom HTTPS Endpoint)'),
                'defaultModels' => [
                    'openai/gpt-4.1-mini',
                    'meta-llama/llama-3.3-70b-instruct',
                    'qwen/qwen-2.5-72b-instruct',
                ],
                'needsEndpoint' => true,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveInitialState(?Post $post): array
    {
        $postId = $post && $post->getId() ? (int) $post->getId() : 0;
        if ($postId > 0) {
            try {
                $saved = $this->stateRepository->load($postId);
                if (is_array($saved) && !empty($saved)) {
                    return $saved;
                }
            } catch (\Throwable) {
                // Fall back to reverse-parsing existing content or scaffold below.
            }
        }

        $scaffold = $this->defaultScaffold($post);
        $content = $post ? trim((string) $post->getContent()) : '';
        if ($content !== '') {
            try {
                $parsed = $this->wireframeParser->parseHtml($content, (string) $post->getTitle());
                if (is_array($parsed) && !empty($parsed)) {
                    if (isset($parsed['sitemap']) && is_array($parsed['sitemap'])) {
                        $scaffold['sitemap'] = $parsed['sitemap'];
                    }
                    if (isset($parsed['wireframe']['blocks']) && is_array($parsed['wireframe']['blocks'])
                        && !empty($parsed['wireframe']['blocks'])
                    ) {
                        $scaffold['wireframe'] = $parsed['wireframe'];
                        $scaffold['blocks'] = $parsed['wireframe']['blocks'];
                    } elseif (isset($parsed['blocks']) && is_array($parsed['blocks']) && !empty($parsed['blocks'])) {
                        $scaffold['wireframe'] = ['blocks' => $parsed['blocks']];
                        $scaffold['blocks'] = $parsed['blocks'];
                    } elseif (array_is_list($parsed)) {
                        $scaffold['wireframe'] = ['blocks' => $parsed];
                        $scaffold['blocks'] = $parsed;
                    }
                }
            } catch (\Throwable) {
                // Keep clean default scaffold when parsing fails.
            }
        }

        return $scaffold;
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultScaffold(?Post $post): array
    {
        $blocks = [
            [
                'id' => 'sec-1',
                'type' => 'hero_lead',
                'level' => 2,
                'heading' => (string) __('Quick Answer & Overview'),
                'summary' => (string) __('Lead with a direct 2-3 sentence answer and explain who this guide serves.'),
                'body' => '',
                'skus' => [],
            ],
            [
                'id' => 'sec-2',
                'type' => 'buying_criteria',
                'level' => 2,
                'heading' => (string) __('Key Buying Criteria'),
                'summary' => (string) __('Compare trade-offs, specifications, and selection factors.'),
                'body' => '',
                'skus' => [],
            ],
            [
                'id' => 'sec-3',
                'type' => 'product_cards_slot',
                'level' => 2,
                'heading' => (string) __('Featured Products'),
                'summary' => (string) __('Inline Magento storefront product cards rendered via [blog-products].'),
                'body' => '[blog-products]',
                'skus' => [],
            ],
            [
                'id' => 'sec-4',
                'type' => 'care_and_faq',
                'level' => 2,
                'heading' => (string) __('Care & Common Questions'),
                'summary' => (string) __('Short Q&A pairs readers and answer engines can quote.'),
                'body' => '',
                'skus' => [],
            ],
        ];

        return [
            'version' => 1,
            'language' => 'English',
            'store_id' => $post && $post->getStoreId() ? (int) $post->getStoreId() : 0,
            'brief' => [
                'overview' => '',
                'goals' => '',
                'target_audience' => '',
                'brand_voice' => '',
                'constraints' => '',
                'completeness_score' => 0,
                'follow_up_questions' => [],
            ],
            'seo' => [
                'title' => $post ? (string) $post->getTitle() : '',
                'author' => $post ? (string) $post->getAuthor() : '',
                'url_key' => $post ? (string) $post->getUrlKey() : '',
                'excerpt' => $post ? (string) $post->getExcerpt() : '',
                'meta_title' => $post ? (string) $post->getMetaTitle() : '',
                'meta_description' => $post ? (string) $post->getMetaDescription() : '',
                'featured_image' => $post ? (string) $post->getFeaturedImage() : '',
                'product_skus' => '',
            ],
            'sitemap' => [
                'nodes' => array_map(
                    static fn (array $b, int $i): array => [
                        'id' => 'node-' . ($i + 1),
                        'title' => $b['heading'],
                        'level' => $b['level'],
                        'block_id' => $b['id'],
                        'goal' => $b['summary'],
                    ],
                    $blocks,
                    array_keys($blocks)
                ),
            ],
            'wireframe' => ['blocks' => $blocks],
            'blocks' => $blocks,
            'design_preset' => DesignPresets::DEFAULT_PRESET,
            'design_tokens' => [],
            'design' => [
                'preset' => DesignPresets::DEFAULT_PRESET,
                'reading_mode' => false,
                'show_toc' => true,
                'notes' => '',
            ],
            'agent_runs' => [],
        ];
    }

    /**
     * @return list<string>
     */
    private function getFormaCssUrls(): array
    {
        $assets = [
            'ThirdParty_BlogArticle::css/blogarticle-base.css',
            'ThirdParty_BlogArticle::css/blogarticle.css',
            'ThirdParty_BlogArticle::css/blogarticle-post.css',
            'ThirdParty_BlogArticle::css/blogarticle-toc.css',
            'ThirdParty_BlogArticle::css/blogarticle-presets.css',
        ];
        $urls = [];
        foreach ($assets as $asset) {
            try {
                $url = $this->getViewFileUrl($asset, ['area' => 'frontend']);
            } catch (\Throwable) {
                try {
                    $url = $this->getViewFileUrl($asset);
                } catch (\Throwable) {
                    $url = '';
                }
            }
            if ($url !== '') {
                $urls[] = $url;
            }
        }
        return $urls;
    }

    private function buildPublicMcpEndpoint(): string
    {
        try {
            $store = $this->storeManager->getDefaultStoreView() ?: $this->storeManager->getStore();
            if ($store) {
                return rtrim((string) $store->getBaseUrl(), '/') . '/blog/mcp/endpoint';
            }
        } catch (\Throwable) {
            // Fall back to relative path when no storefront base URL is available.
        }
        return '/blog/mcp/endpoint';
    }
}
