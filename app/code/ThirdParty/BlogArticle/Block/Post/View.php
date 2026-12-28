<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Block\Post;

use Magento\Catalog\Model\Product;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Api\CommentRepositoryInterface;
use ThirdParty\BlogArticle\Api\PostRepositoryInterface;
use ThirdParty\BlogArticle\Model\Catalog\StorefrontProducts;
use ThirdParty\BlogArticle\Model\CategoryFactory;
use ThirdParty\BlogArticle\Model\CommentSpamGuard;
use ThirdParty\BlogArticle\Model\Config;
use ThirdParty\BlogArticle\Model\Discovery\RobotsPolicy;
use ThirdParty\BlogArticle\Model\Editorial\Studio\StateRepository;
use ThirdParty\BlogArticle\Model\FeaturedImageUploader;
use ThirdParty\BlogArticle\Model\Post;
use ThirdParty\BlogArticle\Model\PostFactory;
use ThirdParty\BlogArticle\Model\PostFilter;
use ThirdParty\BlogArticle\Model\PostVisibility;
use ThirdParty\BlogArticle\Model\PostProductLink;
use ThirdParty\BlogArticle\Model\PostTagLink;
use ThirdParty\BlogArticle\Model\ResourceModel\Post\CollectionFactory as PostCollectionFactory;
use ThirdParty\BlogArticle\Model\Seo\HreflangBuilder;
use ThirdParty\BlogArticle\Model\TagFactory;

class View extends Template implements IdentityInterface
{
    private PostFactory $postFactory;
    private PostRepositoryInterface $postRepository;
    private PostTagLink $postTagLink;
    private PostProductLink $postProductLink;
    private StorefrontProducts $storefrontProducts;
    private ?array $linkedProductIds = null;
    private bool $productsInline = false;
    private TagFactory $tagFactory;
    private CategoryFactory $categoryFactory;
    private FeaturedImageUploader $imageUploader;
    private CommentRepositoryInterface $commentRepository;
    private Config $config;
    private FormKey $formKey;
    private DateTime $dateTime;
    private PostFilter $postFilter;
    private PostCollectionFactory $postCollectionFactory;
    private StoreManagerInterface $storeManager;
    private ?Post $post = null;
    private ?array $related = null;
    private ?array $relatedProducts = null;
    private ?array $neighbors = null;
    private ?array $tags = null;
    private ?array $categoryInfo = null;
    private HreflangBuilder $hreflangBuilder;
    private PostVisibility $postVisibility;
    /** @var array<int, array{id:string,level:int,text:string}>|null */
    private ?array $tocItems = null;
    /** @var string|null prepared body HTML cache */
    private ?string $preparedContentHtml = null;
    private ?bool $isPreviewMode = null;
    private ?StateRepository $studioStates = null;

    public function __construct(
        Context $context,
        PostFactory $postFactory,
        PostRepositoryInterface $postRepository,
        PostTagLink $postTagLink,
        PostProductLink $postProductLink,
        StorefrontProducts $storefrontProducts,
        TagFactory $tagFactory,
        CategoryFactory $categoryFactory,
        FeaturedImageUploader $imageUploader,
        CommentRepositoryInterface $commentRepository,
        Config $config,
        FormKey $formKey,
        DateTime $dateTime,
        PostFilter $postFilter,
        PostCollectionFactory $postCollectionFactory,
        StoreManagerInterface $storeManager,
        HreflangBuilder $hreflangBuilder,
        PostVisibility $postVisibility,
        array $data = [],
        ?StateRepository $studioStates = null
    ) {
        $this->postFactory = $postFactory;
        $this->postRepository = $postRepository;
        $this->postTagLink = $postTagLink;
        $this->postProductLink = $postProductLink;
        $this->storefrontProducts = $storefrontProducts;
        $this->tagFactory = $tagFactory;
        $this->categoryFactory = $categoryFactory;
        $this->imageUploader = $imageUploader;
        $this->commentRepository = $commentRepository;
        $this->config = $config;
        $this->formKey = $formKey;
        $this->dateTime = $dateTime;
        $this->postFilter = $postFilter;
        $this->postCollectionFactory = $postCollectionFactory;
        $this->storeManager = $storeManager;
        $this->hreflangBuilder = $hreflangBuilder;
        $this->postVisibility = $postVisibility;
        $this->studioStates = $studioStates;
        parent::__construct($context, $data);
    }

    /**
     * Optional non-default Forma theme preset key saved from AI Studio Design stage.
     * Empty string preserves the default Forma storefront styling unchanged.
     */
    public function getDesignTheme(): string
    {
        $post = $this->getPost();
        if (!$post || !$post->getId() || $this->studioStates === null) {
            return '';
        }
        try {
            return $this->studioStates->getDesignPreset((int) $post->getId());
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * {@inheritdoc}
     */
    protected function _prepareLayout()
    {
        parent::_prepareLayout();
        $this->addBreadcrumbs();
        $canonical = $this->getCanonicalUrl();
        if ($canonical !== '') {
            $this->pageConfig->addRemotePageAsset(
                $canonical,
                'canonical',
                ['attributes' => ['rel' => 'canonical']]
            );
        }
        $robots = $this->getRobotsContent();
        if ($robots !== '') {
            $this->pageConfig->setRobots($robots);
        }
        return $this;
    }

    /**
     * Preserve stricter store-level robots settings when the post supplies its own metadata.
     */
    public function getRobotsContent(): string
    {
        if ($this->isPreviewMode()) {
            return 'NOINDEX,NOFOLLOW';
        }
        $post = $this->getPost();
        if (!$post) {
            return '';
        }
        return RobotsPolicy::forPage($this->config->getDefaultRobots(), (string) $post->getData('meta_robots'));
    }

    /** Only public posts permitting indexing and snippets may supply discovery metadata. */
    public function isIndexable(): bool
    {
        return $this->config->allowsDiscovery()
            && $this->getPost() !== null
            && !$this->isPreviewMode()
            && RobotsPolicy::allowsDiscovery($this->getRobotsContent());
    }

    /**
     * True when viewing via a valid signed ?preview= token (draft/scheduled).
     */
    public function isPreviewMode(): bool
    {
        if ($this->isPreviewMode !== null) {
            return $this->isPreviewMode;
        }
        $this->isPreviewMode = false;
        $token = trim((string) $this->getRequest()->getParam('preview', ''));
        if ($token === '') {
            return false;
        }
        // Resolve post id without full visibility gate for token check.
        $post = $this->postFactory->create();
        $urlKey = (string) $this->getRequest()->getParam('url_key', '');
        $id = (int) $this->getRequest()->getParam('id', 0);
        if ($urlKey !== '') {
            $post->load($urlKey, 'url_key');
        } elseif ($id) {
            $post->load($id);
        }
        $this->isPreviewMode = $this->postVisibility->isPreviewAllowed($post, $token);
        return $this->isPreviewMode;
    }

    public function isLazyLoadImagesEnabled(): bool
    {
        return $this->config->isLazyLoadImagesEnabled();
    }

    /**
     * Optional amphtml URL for discovery (external AMP layer). Empty when disabled.
     */
    public function getAmpHtmlUrl(): string
    {
        if (!$this->config->isAmpHtmlEnabled()) {
            return '';
        }
        $pattern = $this->config->getAmpHtmlUrlPattern();
        if ($pattern === '') {
            return '';
        }
        $post = $this->getPost();
        if (!$post) {
            return '';
        }
        $urlKey = trim((string) $post->getUrlKey());
        $baseUrl = rtrim($this->getBaseUrl(), '/') . '/';
        $url = str_replace(
            ['{base_url}', '{url_key}', '{post_id}'],
            [$baseUrl, $urlKey, (string) (int) $post->getId()],
            $pattern
        );
        return trim($url);
    }

    private function addBreadcrumbs(): void
    {
        $breadcrumbs = $this->getLayout()->getBlock('breadcrumbs');
        if (!$breadcrumbs) {
            return;
        }
        $breadcrumbs->addCrumb(
            'home',
            [
                'label' => __('Home'),
                'title' => __('Go to Home Page'),
                'link' => $this->getBaseUrl(),
            ]
        );
        $blogName = $this->config->getBlogName();
        $breadcrumbs->addCrumb(
            'blog',
            [
                'label' => $blogName,
                'title' => $blogName,
                'link' => $this->getListUrl(),
            ]
        );
        $categoryName = $this->getCategoryName();
        $categoryUrl = $this->getCategoryUrl();
        if ($categoryName !== '' && $categoryUrl !== '') {
            $breadcrumbs->addCrumb(
                'category',
                [
                    'label' => $categoryName,
                    'title' => $categoryName,
                    'link' => $categoryUrl,
                ]
            );
        }
        $post = $this->getPost();
        if ($post) {
            $breadcrumbs->addCrumb(
                'post',
                [
                    'label' => $post->getTitle(),
                    'title' => $post->getTitle(),
                ]
            );
        }
    }

    /**
     * @return Post|null
     */
    public function getPost()
    {
        if ($this->post !== null) {
            return $this->post;
        }

        $post = $this->postFactory->create();
        $urlKey = (string) $this->getRequest()->getParam('url_key', '');
        $id = (int) $this->getRequest()->getParam('id', 0);

        if ($urlKey !== '') {
            $post->load($urlKey, 'url_key');
        } elseif ($id) {
            $post->load($id);
        }

        if (!$post->getId()) {
            $this->post = null;
            return null;
        }
        $preview = trim((string) $this->getRequest()->getParam('preview', ''));
        $this->isPreviewMode = $this->postVisibility->isPreviewAllowed($post, $preview);

        if (!$this->postVisibility->isVisible($post, $this->isPreviewMode)) {
            $this->post = null;
            return null;
        }

        $this->post = $post;
        return $this->post;
    }

    /**
     * @return \ThirdParty\BlogArticle\Api\Data\PostInterface[]
     */
    public function getRelatedPosts(): array
    {
        if ($this->related !== null) {
            return $this->related;
        }
        $post = $this->getPost();
        if (!$post) {
            $this->related = [];
            return $this->related;
        }
        try {
            $limit = $this->config->getRelatedPostsLimit();
            $this->related = $this->postRepository->getRelated((int) $post->getId(), $limit);
        } catch (\Exception $e) {
            $this->related = [];
        }
        return $this->related;
    }

    /**
     * @param \ThirdParty\BlogArticle\Api\Data\PostInterface|Post $post
     * @return string
     */
    public function getPostUrl($post): string
    {
        $urlKey = (string) $post->getUrlKey();
        if ($urlKey !== '') {
            return $this->getUrl('', ['_direct' => 'blog/' . $urlKey]);
        }
        return $this->getUrl('blog/post/view', ['id' => (int) $post->getPostId() ?: (int) $post->getId()]);
    }

    /**
     * @return string[]
     */
    public function getTagNames(): array
    {
        $names = [];
        foreach ($this->getTags() as $tag) {
            $names[] = $tag['name'];
        }
        return $names;
    }

    /**
     * Active tags with name + url for linking.
     *
     * @return array<int, array{name:string,url:string,url_key:string}>
     */
    public function getTags(): array
    {
        if ($this->tags !== null) {
            return $this->tags;
        }
        $post = $this->getPost();
        if (!$post) {
            return [];
        }
        $tags = [];
        foreach ($this->postTagLink->getTagIdsForPost((int) $post->getId()) as $tagId) {
            $tag = $this->tagFactory->create()->load($tagId);
            if (!$tag->getId() || !(int) $tag->getIsActive()) {
                continue;
            }
            $urlKey = (string) $tag->getUrlKey();
            $tags[] = [
                'name' => (string) $tag->getName(),
                'url_key' => $urlKey,
                'url' => $urlKey !== ''
                    ? $this->getUrl('', ['_direct' => 'blog/tag/' . $urlKey])
                    : $this->getUrl('blog/index/index', ['tag_id' => $tagId]),
            ];
        }
        $this->tags = $tags;
        return $tags;
    }

    public function getCategoryName(): string
    {
        return $this->getCategoryInfo()['name'];
    }

    public function getCategoryUrl(): string
    {
        return $this->getCategoryInfo()['url'];
    }

    private function getCategoryInfo(): array
    {
        if ($this->categoryInfo !== null) {
            return $this->categoryInfo;
        }
        $this->categoryInfo = ['name' => '', 'url' => ''];
        $post = $this->getPost();
        if ($post && (int) $post->getCategoryId()) {
            $category = $this->categoryFactory->create()->load((int) $post->getCategoryId());
            if ($category->getId() && (int) $category->getIsActive()) {
                $key = (string) $category->getUrlKey();
                $this->categoryInfo = [
                    'name' => (string) $category->getName(),
                    'url' => $key !== ''
                        ? $this->getUrl('', ['_direct' => 'blog/category/' . $key, '_nosid' => true])
                        : $this->getUrl('blog/index/index', ['category_id' => (int) $category->getId(), '_nosid' => true]),
                ];
            }
        }
        return $this->categoryInfo;
    }

    /**
     * Estimated reading time in minutes (min 1).
     */
    public function getReadingMinutes(): int
    {
        $post = $this->getPost();
        if (!$post) {
            return 1;
        }
        $text = trim(strip_tags((string) $post->getContent()));
        $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        $count = is_array($words) ? count($words) : 0;
        return max(1, (int) ceil($count / 200));
    }

    public function isShareLinksEnabled(): bool
    {
        return $this->config->isShareLinksEnabled();
    }

    /**
     * Share links (X/Twitter, Facebook, LinkedIn, mailto). Empty when disabled in config.
     *
     * @return array<string, string>
     */
    public function getShareLinks(): array
    {
        if (!$this->isShareLinksEnabled()) {
            return [];
        }
        $url = rawurlencode($this->getCanonicalUrl());
        $title = rawurlencode($this->getPageTitle());
        return [
            'twitter' => 'https://twitter.com/intent/tweet?url=' . $url . '&text=' . $title,
            'facebook' => 'https://www.facebook.com/sharer/sharer.php?u=' . $url,
            'linkedin' => 'https://www.linkedin.com/sharing/share-offsite/?url=' . $url,
            'email' => 'mailto:?subject=' . $title . '&body=' . $url,
        ];
    }

    /**
     * Previous / next public posts by publish sort (newer = next).
     *
     * @return array{prev:?Post,next:?Post}
     */
    public function getNeighborPosts(): array
    {
        if ($this->neighbors !== null) {
            return $this->neighbors;
        }
        $this->neighbors = ['prev' => null, 'next' => null];
        $post = $this->getPost();
        if (!$post) {
            return $this->neighbors;
        }

        if (!$this->postVisibility->isActiveAndPublished($post)) {
            return $this->neighbors;
        }
        $storeId = (int) $this->storeManager->getStore()->getId();
        $published = $post->getPublishedAt() ?: $post->getCreationTime();
        $date = 'IFNULL(main_table.published_at, main_table.creation_time)';
        // A post ID breaks ties for imports and posts scheduled at the same time.
        foreach (['prev' => ['<', 'DESC'], 'next' => ['>', 'ASC']] as $key => [$operator, $order]) {
            $collection = $this->postCollectionFactory->create();
            $this->postFilter->applyActiveOnly($collection);
            $this->postFilter->applyPublishedOnly($collection);
            $this->postFilter->applyStoreId($collection, $storeId);
            $collection->getSelect()
                ->where("($date, main_table.post_id) $operator (?, " . (int) $post->getId() . ')', $published)
                ->order(new \Magento\Framework\DB\Sql\Expression("$date $order"))
                ->order("main_table.post_id $order");
            $collection->setPageSize(1);
            $item = $collection->getFirstItem();
            if ($item->getId()) {
                $this->neighbors[$key] = $item;
            }
        }
        return $this->neighbors;
    }

    public function getPreviousPost(): ?Post
    {
        return $this->getNeighborPosts()['prev'];
    }

    public function getNextPost(): ?Post
    {
        return $this->getNeighborPosts()['next'];
    }

    public function getListUrl(): string
    {
        return $this->getUrl('', ['_direct' => 'blog/', '_nosid' => true]);
    }

    public function getCanonicalUrl(): string
    {
        $post = $this->getPost();
        if (!$post) {
            return '';
        }
        $urlKey = (string) $post->getUrlKey();
        if ($urlKey !== '') {
            return $this->getUrl('', ['_direct' => 'blog/' . $urlKey, '_nosid' => true]);
        }
        return $this->getUrl('blog/post/view', ['id' => (int) $post->getId(), '_nosid' => true]);
    }

    /**
     * @return array<int, array{hreflang:string,href:string}>
     */
    public function getHreflangLinks(): array
    {
        $post = $this->getPost();
        if (!$post) {
            return [];
        }
        $urlKey = trim((string) $post->getUrlKey());
        $path = $urlKey !== '' ? 'blog/' . $urlKey : 'blog/post/view/id/' . (int) $post->getId();
        $storeId = $post->getStoreId() ? (int) $post->getStoreId() : null;
        return $this->hreflangBuilder->buildForPath($path, $storeId);
    }

    public function isReadingMode(): bool
    {
        return (bool) $this->getRequest()->getParam('reading');
    }

    public function isReadingModeLinkEnabled(): bool
    {
        return $this->config->isReadingModeLinkEnabled();
    }

    public function getReadingModeUrl(): string
    {
        $url = $this->getCanonicalUrl();
        if ($url === '') {
            return '';
        }
        $sep = strpos($url, '?') === false ? '?' : '&';
        return $url . $sep . 'reading=1';
    }

    public function getStandardModeUrl(): string
    {
        return $this->getCanonicalUrl();
    }

    public function getPageTitle(): string
    {
        $post = $this->getPost();
        if (!$post) {
            return (string) __('Blog post');
        }
        $meta = trim((string) $post->getMetaTitle());
        return $meta !== '' ? $meta : (string) $post->getTitle();
    }

    public function getMetaDescription(): string
    {
        $post = $this->getPost();
        if (!$post) {
            return '';
        }
        return $post->getSeoDescription();
    }

    public function getAllowedContentTags(): array
    {
        return [
            'p', 'br', 'em', 'strong', 'b', 'i', 'ul', 'ol', 'li', 'a',
            'h2', 'h3', 'h4', 'blockquote', 'code', 'pre', 'figure', 'figcaption',
        ];
    }

    public function isTocEnabled(): bool
    {
        return $this->config->isTocEnabled();
    }

    public function isReadingProgressEnabled(): bool
    {
        return $this->config->isReadingProgressEnabled();
    }

    /**
     * Table of contents built from h2–h4 in the post body (empty when disabled or below threshold).
     *
     * @return array<int, array{id:string,level:int,text:string}>
     */
    public function getTocItems(): array
    {
        $this->getPreparedContentHtml();
        if (!$this->isTocEnabled() || !is_array($this->tocItems)) {
            return [];
        }
        $min = $this->config->getTocMinHeadings();
        if (count($this->tocItems) < $min) {
            return [];
        }
        return $this->tocItems;
    }

    /**
     * Escaped post HTML with heading IDs (for TOC anchors) and optional lazy-load on &lt;img&gt;.
     */
    public function getPreparedContentHtml(): string
    {
        if ($this->preparedContentHtml !== null) {
            return $this->preparedContentHtml;
        }

        $post = $this->getPost();
        if (!$post) {
            $this->preparedContentHtml = '';
            $this->tocItems = [];
            return '';
        }

        $html = $this->renderArticleBody((string) $post->getContent());
        $this->tocItems = [];

        if ($html !== '') {
            $html = $this->injectHeadingIdsAndBuildToc($html);
        }

        // Only a dedicated, sanitized paragraph can place the block. Other text stays literal.
        $html = preg_replace_callback(
            '~<p>\s*\[blog-products\]\s*</p>~i',
            function (): string {
                if ($this->productsInline) {
                    return '';
                }
                $this->productsInline = true;
                return $this->getChildHtml('products');
            },
            $html
        ) ?? $html;
        $this->preparedContentHtml = $html;
        return $html;
    }

    /** Magento's HTML escaper prohibits images. Parse once and emit only approved nodes and attributes. */
    private function renderArticleBody(string $source): string
    {
        if ($source === '') {
            return '';
        }
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $loaded = $dom->loadHTML(
            '<html><head><meta charset="utf-8"></head><body>' . $source . '</body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        );
        $body = $loaded ? $dom->getElementsByTagName('body')->item(0) : null;
        return $body ? $this->renderArticleChildren($body, $this->getAllowedContentTags()) : '';
    }

    private function renderArticleChildren(\DOMNode $parent, array $tags): string
    {
        $html = '';
        foreach ($parent->childNodes as $node) {
            if ($node instanceof \DOMText) {
                $html .= $this->escapeHtml((string) $node->nodeValue, []);
                continue;
            }
            if (!$node instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($node->tagName);
            if (in_array($tag, [
                'script', 'style', 'iframe', 'object', 'embed', 'video', 'audio', 'svg', 'math',
                'noscript', 'template', 'textarea', 'form', 'title', 'head',
            ], true) || $node->hasAttribute('hidden')) {
                continue;
            }
            if ($tag === 'img') {
                $html .= $this->renderArticleImage($node);
                continue;
            }
            $inner = $this->renderArticleChildren($node, $tags);
            if (!in_array($tag, $tags, true)) {
                $html .= $inner;
                continue;
            }
            if ($tag === 'br') {
                $html .= '<br>';
                continue;
            }
            $attributes = '';
            if ($tag === 'a') {
                $href = trim($node->getAttribute('href'));
                if ($href === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $href)
                    || str_starts_with($href, '//')
                    || html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8') !== $href
                    || (str_contains($href, ':') && !preg_match('~^(?:https?://|mailto:|tel:)~i', $href))
                ) {
                    $html .= $inner;
                    continue;
                }
                $attributes = ' href="' . $this->escapeUrl($href) . '"';
                if ($node->hasAttribute('title')) {
                    $attributes .= ' title="' . $this->escapeHtmlAttr($node->getAttribute('title')) . '"';
                }
            } elseif (in_array($tag, ['h2', 'h3', 'h4'], true) && $node->hasAttribute('id')) {
                $attributes = ' id="' . $this->escapeHtmlAttr($this->sanitizeHeadingId($node->getAttribute('id'))) . '"';
            }
            $html .= '<' . $tag . $attributes . '>' . $inner . '</' . $tag . '>';
        }
        return $html;
    }

    private function renderArticleImage(\DOMElement $image): string
    {
        $source = trim($image->getAttribute('src'));
        if (preg_match('~^\{\{media\s+url=(["\'])([^"\']+)\1\s*\}\}$~iD', $source, $media)) {
            $source = $media[2];
        }
        if ($source === '' || preg_match('/[\x00-\x1f\x7f\\\\]/', $source) || str_starts_with($source, '//')) {
            return '';
        }
        if (preg_match('~^https?://~i', $source)) {
            if (!filter_var($source, FILTER_VALIDATE_URL) || parse_url($source, PHP_URL_USER) !== null) {
                return '';
            }
            $path = ltrim((string) parse_url($source, PHP_URL_PATH), '/');
        } else {
            $path = preg_replace('~^/?media/~', '', $source);
            if (!preg_match('~^(?:blogarticle|wysiwyg|catalog/product)/~', $path)) {
                return '';
            }
        }
        // Reject traversal, encoded separators and active document formats before resolving media paths.
        if (preg_match('/%(?:2f|5c)/i', $path)
            || !preg_match('~^(?:[\pL\pN_-][\pL\pN_. -]*/)*[\pL\pN_-][\pL\pN_. -]*\.(?:jpe?g|png|gif|webp|avif)$~iuD', rawurldecode($path))
        ) {
            return '';
        }
        $url = $this->imageUploader->resolveUrl($source);
        $html = '<img src="' . $this->escapeUrl($url) . '" alt="' . $this->escapeHtmlAttr($image->getAttribute('alt')) . '"';
        foreach (['width', 'height'] as $dimension) {
            $value = $image->getAttribute($dimension);
            if (preg_match('/^[1-9]\d{0,4}$/D', $value)) {
                $html .= ' ' . $dimension . '="' . (int) $value . '"';
            }
        }
        if ($image->getAttribute('loading') === 'eager') {
            $html .= ' loading="eager"';
        } elseif ($this->isLazyLoadImagesEnabled()) {
            $html .= ' loading="lazy" decoding="async"';
        }
        return $html . '>';
    }

    /**
     * Add stable id attributes to h2–h4 and collect TOC entries.
     */
    private function injectHeadingIdsAndBuildToc(string $html): string
    {
        $used = [];
        $items = [];
        $result = (string) preg_replace_callback(
            '/<(h([2-4]))(\b[^>]*)>(.*?)<\/\1>/is',
            function (array $m) use (&$used, &$items): string {
                $tag = strtolower($m[1]);
                $level = (int) $m[2];
                $attrs = $m[3];
                $inner = $m[4];
                $text = trim(html_entity_decode(strip_tags($inner), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($text === '') {
                    return $m[0];
                }

                $id = '';
                if (preg_match('/\bid\s*=\s*(["\'])([^"\']+)\1/i', $attrs, $idMatch)) {
                    $id = $this->sanitizeHeadingId($idMatch[2]);
                }
                if ($id === '') {
                    $id = $this->slugifyHeading($text);
                }
                if ($id === '') {
                    $id = 'section';
                }
                $base = $id;
                $n = 2;
                while (isset($used[$id])) {
                    $id = $base . '-' . $n;
                    $n++;
                }
                $used[$id] = true;

                $items[] = [
                    'id' => $id,
                    'level' => $level,
                    'text' => $text,
                ];

                // Strip existing id attribute then inject sanitized one.
                $attrs = preg_replace('/\s*\bid\s*=\s*(["\'])[^"\']*\1/i', '', $attrs) ?? $attrs;
                return '<' . $tag . $attrs . ' id="' . $this->escapeHtmlAttr($id) . '">' . $inner . '</' . $tag . '>';
            },
            $html
        );

        $this->tocItems = $items;
        return $result !== '' ? $result : $html;
    }

    private function sanitizeHeadingId(string $id): string
    {
        $id = strtolower(trim($id));
        $id = preg_replace('/[^a-z0-9\-_]+/', '-', $id) ?? '';
        $id = trim($id, '-_');
        return $id;
    }

    private function slugifyHeading(string $text): string
    {
        $text = strtolower($text);
        if (function_exists('iconv') && mb_check_encoding($text, 'UTF-8')) {
            $trans = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            if (is_string($trans) && $trans !== '') {
                $text = $trans;
            }
        }
        $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
        return trim($text, '-');
    }

    public function getFeaturedImageUrl(): string
    {
        $post = $this->getPost();
        if (!$post) {
            return '';
        }
        return $this->imageUploader->resolveUrl(
            $post->getFeaturedImage() ? (string) $post->getFeaturedImage() : null
        );
    }

    public function isCommentsEnabled(): bool
    {
        return $this->config->isCommentsEnabled();
    }

    /**
     * @return \ThirdParty\BlogArticle\Api\Data\CommentInterface[]
     */
    public function getComments(): array
    {
        $post = $this->getPost();
        if (!$post || !$this->isCommentsEnabled()) {
            return [];
        }
        return $this->commentRepository->getListByPostId((int) $post->getId());
    }

    public function getCommentFormAction(): string
    {
        return $this->getUrl('blog/comment/post');
    }

    public function getFormKeyValue(): string
    {
        return $this->formKey->getFormKey();
    }

    public function getCommentFormTimestamp(): int
    {
        return (int) $this->dateTime->gmtTimestamp();
    }

    public function getCommentHoneypotField(): string
    {
        return CommentSpamGuard::HONEYPOT_FIELD;
    }

    public function getCommentTimestampField(): string
    {
        return CommentSpamGuard::TIMESTAMP_FIELD;
    }

    public function isSpamProtectionEnabled(): bool
    {
        return $this->config->isCommentSpamProtectionEnabled();
    }

    public function isRecaptchaEnabled(): bool
    {
        return $this->config->isRecaptchaEnabled() && $this->config->getRecaptchaSiteKey() !== '';
    }

    public function getRecaptchaSiteKey(): string
    {
        return $this->config->getRecaptchaSiteKey();
    }

    public function getAuthorName(): string
    {
        $post = $this->getPost();
        if (!$post) {
            return '';
        }
        return trim((string) $post->getAuthor());
    }

    public function getAuthorUrl(): string
    {
        $name = $this->getAuthorName();
        if ($name === '') {
            return '';
        }
        $slug = strtolower(preg_replace('/[\s_]+/', '-', $name) ?? $name);
        $slug = trim((string) $slug, '-');
        if ($slug === '') {
            return '';
        }
        return $this->getUrl('', ['_direct' => 'blog/author/' . rawurlencode($slug), '_nosid' => true]);
    }

    public function getProductCardsHtml(): string
    {
        return $this->productsInline ? '' : $this->getChildHtml('products');
    }

    /** @return list<int> */
    private function getLinkedProductIds(): array
    {
        if ($this->linkedProductIds === null) {
            $id = (int) $this->getPost()?->getId();
            $this->linkedProductIds = $id > 0 ? $this->postProductLink->getProductIdsForPost($id) : [];
        }
        return $this->linkedProductIds;
    }

    /** @return list<array{id:int,name:string,url:string,sku:string,product:Product}> */
    public function getRelatedProducts(): array
    {
        if ($this->relatedProducts !== null) {
            return $this->relatedProducts;
        }
        $this->relatedProducts = [];
        try {
            $ids = $this->getLinkedProductIds();
            if (!$ids) {
                return [];
            }
            $products = $this->storefrontProducts->load($ids, (int) $this->storeManager->getStore()->getId());
            foreach ($ids as $id) {
                $product = $products[$id] ?? null;
                if ($product) {
                    $this->relatedProducts[] = [
                        'id' => $id,
                        'name' => (string) $product->getName(),
                        'url' => (string) $product->getProductUrl(),
                        'sku' => (string) $product->getSku(),
                        'product' => $product,
                    ];
                }
            }
        } catch (\Exception $error) {
            $this->_logger->warning('Could not load products for blog article.', ['exception' => $error]);
            $this->relatedProducts = [];
        }
        return $this->relatedProducts;
    }

    /**
     * JSON-LD Article structured data for SEO.
     */
    public function getJsonLd(): string
    {
        if (!$this->isIndexable()) {
            return '';
        }
        $post = $this->getPost();
        $canonical = $this->getCanonicalUrl();
        $listUrl = $this->getListUrl();
        $blogName = $this->config->getBlogName();
        $data = [
            '@type' => ['Article', 'BlogPosting'],
            '@id' => $canonical . '#article',
            'url' => $canonical,
            'headline' => (string) $post->getTitle(),
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => $canonical,
                'breadcrumb' => ['@id' => $canonical . '#breadcrumb'],
            ],
            'isPartOf' => [
                '@type' => 'Blog',
                '@id' => $listUrl . '#blog',
                'name' => $blogName,
                'url' => $listUrl,
            ],
        ];
        $locale = trim((string) $this->storeManager->getStore()->getConfig('general/locale/code'));
        if ($locale !== '') {
            $data['inLanguage'] = str_replace('_', '-', $locale);
        }
        $description = $this->getMetaDescription();
        if ($description !== '') {
            $data['description'] = $description;
        }
        $published = $this->formatOpenGraphDate((string) ($post->getPublishedAt() ?: $post->getCreationTime()));
        $modified = $this->formatOpenGraphDate((string) $post->getUpdateTime());
        if ($published !== '') {
            $data['datePublished'] = $published;
        }
        if ($modified !== '' && $modified >= $published) {
            $data['dateModified'] = $modified;
        }
        $author = $this->getAuthorName();
        if ($author !== '') {
            $authorNode = [
                '@type' => 'Person',
                'name' => $author,
            ];
            $authorUrl = $this->getAuthorUrl();
            if ($authorUrl !== '') {
                $authorNode['url'] = $authorUrl;
            }
            $data['author'] = $authorNode;
        }
        $section = $this->getCategoryName();
        if ($section !== '') {
            $data['articleSection'] = $section;
        }
        $tagNames = $this->getTagNames();
        if ($tagNames) {
            $data['keywords'] = implode(', ', $tagNames);
        }
        $image = $this->getFeaturedImageUrl();
        if ($image !== '') {
            $data['image'] = [$image];
        }

        $items = [
            [
                '@type' => 'ListItem',
                'position' => 1,
                'name' => (string) __('Home'),
                'item' => $this->getBaseUrl(),
            ],
            [
                '@type' => 'ListItem',
                'position' => 2,
                'name' => $blogName,
                'item' => $listUrl,
            ],
        ];
        $categoryUrl = $this->getCategoryUrl();
        $position = 3;
        if ($section !== '' && $categoryUrl !== '') {
            $items[] = [
                '@type' => 'ListItem',
                'position' => $position,
                'name' => $section,
                'item' => $categoryUrl,
            ];
            $position++;
        }
        $items[] = [
            '@type' => 'ListItem',
            'position' => $position,
            'name' => (string) $post->getTitle(),
            'item' => $canonical,
        ];
        $breadcrumb = [
            '@type' => 'BreadcrumbList',
            '@id' => $canonical . '#breadcrumb',
            'itemListElement' => $items,
        ];

        $graph = [
            '@context' => 'https://schema.org',
            '@graph' => [$data, $breadcrumb],
        ];
        return (string) json_encode(
            $graph,
            JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );
    }

    /**
     * Open Graph / Twitter meta pairs for the post head block.
     *
     * @return array<int, array{property?:string,name?:string,content:string}>
     */
    public function getSocialMetaTags(): array
    {
        $post = $this->getPost();
        if (!$post || !RobotsPolicy::allowsIndexing($this->getRobotsContent())) {
            return [];
        }
        $title = $this->getPageTitle();
        $description = $this->getMetaDescription();
        $url = $this->getCanonicalUrl();
        $image = $this->getFeaturedImageUrl();
        $tags = [
            ['property' => 'og:type', 'content' => 'article'],
            ['property' => 'og:title', 'content' => $title],
            ['property' => 'og:description', 'content' => $description],
            ['property' => 'og:url', 'content' => $url],
            ['property' => 'og:site_name', 'content' => $this->config->getBlogName()],
            ['name' => 'twitter:card', 'content' => $image !== '' ? 'summary_large_image' : 'summary'],
            ['name' => 'twitter:title', 'content' => $title],
            ['name' => 'twitter:description', 'content' => $description],
        ];
        if ($image !== '') {
            $tags[] = ['property' => 'og:image', 'content' => $image];
            $tags[] = ['name' => 'twitter:image', 'content' => $image];
        }

        $author = $this->getAuthorName();
        if ($author !== '') {
            // Plain-text author (widely supported)
            $tags[] = ['property' => 'article:author', 'content' => $author];
            // Profile URL when author archive exists (Facebook accepts multiple article:author)
            $authorUrl = $this->getAuthorUrl();
            if ($authorUrl !== '') {
                $tags[] = ['property' => 'article:author', 'content' => $authorUrl];
            }
            $tags[] = ['name' => 'author', 'content' => $author];
            $tags[] = ['name' => 'twitter:label1', 'content' => (string) __('Written by')];
            $tags[] = ['name' => 'twitter:data1', 'content' => $author];
        }

        $published = $post->getPublishedAt() ?: $post->getCreationTime();
        if ($published) {
            $iso = $this->formatOpenGraphDate((string) $published);
            if ($iso !== '') {
                $tags[] = ['property' => 'article:published_time', 'content' => $iso];
            }
        }
        $modified = $post->getUpdateTime();
        if ($modified) {
            $iso = $this->formatOpenGraphDate((string) $modified);
            if ($iso !== '') {
                $tags[] = ['property' => 'article:modified_time', 'content' => $iso];
                $tags[] = ['property' => 'og:updated_time', 'content' => $iso];
            }
        }

        $section = $this->getCategoryName();
        if ($section !== '') {
            $tags[] = ['property' => 'article:section', 'content' => $section];
        }
        foreach ($this->getTags() as $tagRow) {
            if (!empty($tagRow['name'])) {
                $tags[] = ['property' => 'article:tag', 'content' => (string) $tagRow['name']];
            }
        }

        return $tags;
    }

    /**
     * Normalize DB datetime to ISO-8601 for Open Graph article times.
     */
    private function formatOpenGraphDate(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new \DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d H:i:s') !== $value) {
            return '';
        }
        return $date->format(DATE_ATOM);
    }

    public function getRootComments(): array
    {
        $roots = [];
        foreach ($this->getComments() as $comment) {
            if (!$comment->getParentId()) {
                $roots[] = $comment;
            }
        }
        return $roots;
    }

    /**
     * Direct replies to a parent comment (single nesting level).
     *
     * @return \ThirdParty\BlogArticle\Api\Data\CommentInterface[]
     */
    public function getReplyComments(int $parentId): array
    {
        if ($parentId <= 0) {
            return [];
        }
        $replies = [];
        foreach ($this->getComments() as $comment) {
            if ((int) $comment->getParentId() === $parentId) {
                $replies[] = $comment;
            }
        }
        return $replies;
    }

    /**
     * Width/height for featured image when file is local (CLS-friendly).
     *
     * @return array{width:?int,height:?int}
     */
    public function getFeaturedImageDimensions(): array
    {
        $post = $this->getPost();
        if (!$post) {
            return ['width' => null, 'height' => null];
        }
        $value = $post->getFeaturedImage() ? (string) $post->getFeaturedImage() : null;
        return $this->imageUploader->getImageDimensions($value);
    }

    /**
     * {@inheritdoc}
     */
    public function getIdentities()
    {
        $post = $this->getPost();
        if (!$post) {
            return [Post::CACHE_TAG];
        }
        $tags = $post->getIdentities();
        // Related posts affect this block output.
        try {
            // Include disabled and unavailable items so re-enabling a product also refreshes the page.
            foreach ($this->getLinkedProductIds() as $id) {
                $tags[] = Product::CACHE_TAG . '_' . $id;
            }
            foreach ($this->getRelatedPosts() as $related) {
                if (method_exists($related, 'getIdentities')) {
                    $tags = array_merge($tags, $related->getIdentities());
                } elseif (method_exists($related, 'getPostId') && $related->getPostId()) {
                    $tags[] = Post::CACHE_TAG . '_' . (int) $related->getPostId();
                }
            }
        } catch (\Throwable $e) {
            // ignore
        }
        return array_values(array_unique($tags));
    }
}
