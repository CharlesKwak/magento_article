<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Block;

use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\Config;
use ThirdParty\BlogArticle\Model\Discovery\ArticleText;
use ThirdParty\BlogArticle\Model\Discovery\RobotsPolicy;
use ThirdParty\BlogArticle\Model\ResourceModel\Category\Collection as CategoryCollection;
use ThirdParty\BlogArticle\Model\ResourceModel\Tag\Collection as TagCollection;
use ThirdParty\BlogArticle\Model\FeaturedImageUploader;
use ThirdParty\BlogArticle\Model\Post;
use ThirdParty\BlogArticle\Model\PostFilter;
use ThirdParty\BlogArticle\Model\PostTagLink;
use ThirdParty\BlogArticle\Model\Seo\HreflangBuilder;
use ThirdParty\BlogArticle\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use ThirdParty\BlogArticle\Model\ResourceModel\Post\Collection;
use ThirdParty\BlogArticle\Model\ResourceModel\Post\CollectionFactory;
use ThirdParty\BlogArticle\Model\ResourceModel\Tag\CollectionFactory as TagCollectionFactory;

class Article extends Template implements IdentityInterface
{
    protected CollectionFactory $collectionFactory;
    private PostFilter $postFilter;
    private Config $config;
    private CategoryCollectionFactory $categoryCollectionFactory;
    private TagCollectionFactory $tagCollectionFactory;
    private PostTagLink $postTagLink;
    private FeaturedImageUploader $imageUploader;
    private StoreManagerInterface $storeManager;
    private HreflangBuilder $hreflangBuilder;
    private ?Collection $posts = null;
    private ?CategoryCollection $categories = null;
    private ?TagCollection $tags = null;
    private ?array $postTagIds = null;
    private array $taxonomyFilters = [];

    public function __construct(
        Context $context,
        CollectionFactory $collectionFactory,
        PostFilter $postFilter,
        Config $config,
        CategoryCollectionFactory $categoryCollectionFactory,
        TagCollectionFactory $tagCollectionFactory,
        PostTagLink $postTagLink,
        FeaturedImageUploader $imageUploader,
        StoreManagerInterface $storeManager,
        HreflangBuilder $hreflangBuilder,
        array $data = []
    ) {
        $this->collectionFactory = $collectionFactory;
        $this->postFilter = $postFilter;
        $this->config = $config;
        $this->categoryCollectionFactory = $categoryCollectionFactory;
        $this->tagCollectionFactory = $tagCollectionFactory;
        $this->postTagLink = $postTagLink;
        $this->imageUploader = $imageUploader;
        $this->storeManager = $storeManager;
        $this->hreflangBuilder = $hreflangBuilder;
        parent::__construct($context, $data);
    }

    /**
     * {@inheritdoc}
     */
    protected function _prepareLayout()
    {
        parent::_prepareLayout();
        $blogName = $this->config->getBlogName();
        $this->pageConfig->getTitle()->set($this->getListPageTitle());
        $this->pageConfig->setDescription($this->getListPageDescription());
        if ($this->getSearchQuery() !== '') {
            $this->pageConfig->setRobots(RobotsPolicy::forPage($this->config->getDefaultRobots(), 'NOINDEX,FOLLOW'));
        }
        $canonical = $this->getCanonicalUrl();
        if ($canonical !== '') {
            $this->pageConfig->addRemotePageAsset(
                $canonical,
                'canonical',
                ['attributes' => ['rel' => 'canonical']]
            );
        }

        $breadcrumbs = $this->getLayout()->getBlock('breadcrumbs');
        if ($breadcrumbs) {
            $breadcrumbs->addCrumb(
                'home',
                [
                    'label' => __('Home'),
                    'title' => __('Go to Home Page'),
                    'link' => $this->getBaseUrl(),
                ]
            );
            $breadcrumbs->addCrumb(
                'blog',
                [
                    'label' => $blogName,
                    'title' => $blogName,
                    'link' => $this->getUrl('blog/index/index'),
                ]
            );
            $heading = $this->getFilterHeading();
            if ($heading !== '') {
                $breadcrumbs->addCrumb(
                    'filter',
                    [
                        'label' => $heading,
                        'title' => $heading,
                    ]
                );
            }
        }
        return $this;
    }

    /**
     * @return Collection
     */
    public function getPosts()
    {
        if ($this->posts === null) {
            $collection = $this->collectionFactory->create();
            $this->postFilter->applyActiveOnly($collection);
            $this->postFilter->applyPublishedOnly($collection);
            $this->postFilter->applyStoreId($collection, (int) $this->storeManager->getStore()->getId());
            $this->postFilter->applySearch($collection, $this->getSearchQuery());
            $this->postFilter->applyCategoryId($collection, $this->getCategoryIdFilter());
            $this->postFilter->applyTagId($collection, $this->getTagIdFilter());
            $this->postFilter->applyAuthorKey($collection, $this->getAuthorKeyFilter());
            $this->postFilter->applyYearMonth($collection, $this->getYearFilter(), $this->getMonthFilter());
            $this->postFilter->applySort($collection, $this->getListSort());
            $collection->setPageSize($this->getPageSize());
            // Assign before resolving the current page, which may need the filtered count.
            $this->posts = $collection;
            $collection->setCurPage($this->getCurrentPage());
        }

        return $this->posts;
    }

    /**
     * Effective list sort: ?sort= overrides config when allowed.
     */
    public function getListSort(): string
    {
        $param = strtolower(trim((string) $this->getRequest()->getParam('sort', '')));
        $allowed = \ThirdParty\BlogArticle\Model\Source\ListSort::allowed();
        if ($param !== '' && in_array($param, $allowed, true)) {
            return $param;
        }
        return $this->config->getDefaultListSort();
    }

    /**
     * @return string
     */
    public function getSearchQuery(): string
    {
        $query = $this->getRequest()->getParam('q');
        return is_string($query) ? trim($query) : '';
    }

    /** @return array{id:?int,key:string} */
    private function taxonomyFilter(string $type): array
    {
        if (isset($this->taxonomyFilters[$type])) {
            return $this->taxonomyFilters[$type];
        }

        $id = (int) $this->getRequest()->getParam($type === 'cat' ? 'category_id' : 'tag_id', 0);
        $raw = $this->getRequest()->getParam($type);
        $key = is_string($raw) ? strtolower(trim($raw)) : '';
        $filter = ['id' => $id > 0 ? $id : null, 'key' => ''];
        if ($id <= 0 && $key !== '') {
            $items = $type === 'cat' ? $this->getActiveCategories() : $this->getActiveTags();
            foreach ($items as $item) {
                // Numeric URL keys like "1" and "01" refer to different entries.
                if (strtolower((string) $item->getUrlKey()) === $key) {
                    $filter = ['id' => (int) $item->getId(), 'key' => (string) $item->getUrlKey()];
                    break;
                }
            }
        }
        return $this->taxonomyFilters[$type] = $filter;
    }

    public function getCategoryIdFilter(): ?int
    {
        return $this->taxonomyFilter('cat')['id'];
    }

    public function getCategoryKeyFilter(): string
    {
        return $this->taxonomyFilter('cat')['key'];
    }

    public function getTagIdFilter(): ?int
    {
        return $this->taxonomyFilter('tag')['id'];
    }

    public function getTagKeyFilter(): string
    {
        return $this->taxonomyFilter('tag')['key'];
    }

    /**
     * Author slug or name from /blog/author/{slug} or ?author=
     */
    public function getAuthorKeyFilter(): string
    {
        return trim((string) $this->getRequest()->getParam('author', ''));
    }

    /**
     * Archive year from /blog/archive/{YYYY} or ?year=
     */
    public function getYearFilter(): ?int
    {
        $year = (int) $this->getRequest()->getParam('year', 0);
        if ($year < 1970 || $year > 2100) {
            return null;
        }
        return $year;
    }

    /**
     * Archive month 1–12 from /blog/archive/{YYYY}/{MM} or ?month=
     */
    public function getMonthFilter(): ?int
    {
        if ($this->getYearFilter() === null) {
            return null;
        }
        $month = (int) $this->getRequest()->getParam('month', 0);
        if ($month < 1 || $month > 12) {
            return null;
        }
        return $month;
    }

    /**
     * @return \ThirdParty\BlogArticle\Model\ResourceModel\Category\Collection
     */
    public function getActiveCategories()
    {
        if ($this->categories !== null) {
            return $this->categories;
        }
        $collection = $this->categoryCollectionFactory->create();
        $collection->addFieldToFilter('is_active', 1);
        $collection->setOrder('sort_order', 'ASC');
        $collection->setOrder('name', 'ASC');
        $this->categories = $collection;
        return $collection;
    }

    /**
     * @return \ThirdParty\BlogArticle\Model\ResourceModel\Tag\Collection
     */
    public function getActiveTags()
    {
        if ($this->tags !== null) {
            return $this->tags;
        }
        $collection = $this->tagCollectionFactory->create();
        $collection->addFieldToFilter('is_active', 1);
        $collection->setOrder('name', 'ASC');
        $this->tags = $collection;
        return $collection;
    }

    /**
     * @param Post $post
     * @return string
     */
    public function getCategoryName(Post $post): string
    {
        $category = $this->getActiveCategories()->getItemById((int) $post->getCategoryId());
        return $category ? (string) $category->getName() : '';
    }

    /** @return string[] */
    public function getTagNames(Post $post): array
    {
        if ($this->postTagIds === null) {
            $ids = array_keys($this->getPosts()->getItems());
            $this->postTagIds = $this->postTagLink->getTagIdsForPosts($ids);
        }
        $names = [];
        foreach ($this->postTagIds[(int) $post->getId()] ?? [] as $tagId) {
            $tag = $this->getActiveTags()->getItemById($tagId);
            if ($tag) {
                $names[] = (string) $tag->getName();
            }
        }
        return $names;
    }

    /**
     * @return int
     */
    public function getCurrentPage(): int
    {
        $page = (int) $this->getRequest()->getParam('p', 1);
        return $page <= 1 ? 1 : min($page, max(1, $this->getLastPageNumber()));
    }

    /**
     * @return int
     */
    public function getPageSize(): int
    {
        $size = (int) $this->getData('page_size');
        if ($size > 0) {
            return $size;
        }
        return $this->config->getPageSize();
    }

    /**
     * @return int
     */
    public function getLastPageNumber(): int
    {
        return (int) $this->getPosts()->getLastPageNumber();
    }

    /**
     * @return int
     */
    public function getTotalCount(): int
    {
        return (int) $this->getPosts()->getSize();
    }

    /**
     * @param int $page
     * @return string
     */
    public function getPageUrl(int $page): string
    {
        return $this->getUrl('', $this->listRoute($this->getListFilters(), $page));
    }

    /** @return int[] */
    public function getVisiblePages(): array
    {
        $last = max(1, $this->getLastPageNumber());
        $current = min($this->getCurrentPage(), $last);
        $middle = range(max(1, $current - 1), min($last, $current + 1));
        return array_values(array_unique([1, ...$middle, $last]));
    }

    public function isAutocompleteEnabled(): bool
    {
        return $this->config->isAutocompleteEnabled();
    }

    public function getSearchFormAction(): string
    {
        return $this->getUrl('', ['_direct' => 'blog/']);
    }

    /** Only carry recognized filters. Changing a filter always resets pagination. */
    public function getListFilters(): array
    {
        $params = [
            'cat' => $this->getCategoryKeyFilter(),
            'tag' => $this->getTagKeyFilter(),
            'author' => $this->getAuthorKeyFilter(),
            'year' => $this->getYearFilter(),
            'month' => $this->getMonthFilter(),
            'q' => $this->getSearchQuery(),
        ];
        if ($params['cat'] === '') {
            $params['category_id'] = $this->getCategoryIdFilter();
        }
        if ($params['tag'] === '') {
            $params['tag_id'] = $this->getTagIdFilter();
        }
        if ($this->getListSort() !== $this->config->getDefaultListSort()) {
            $params['sort'] = $this->getListSort();
        }
        return array_filter($params, static fn ($value) => $value !== null && $value !== '');
    }

    /** Keep the primary clean route and express extra filters as query parameters. */
    private function listRoute(array $params, int $page = 1): array
    {
        $path = 'blog/';
        if (isset($params['cat'])) {
            $path = 'blog/category/' . rawurlencode($params['cat']);
            unset($params['cat']);
        } elseif (isset($params['tag'])) {
            $path = 'blog/tag/' . rawurlencode($params['tag']);
            unset($params['tag']);
        } elseif (isset($params['author'])) {
            $path = 'blog/author/' . rawurlencode($params['author']);
            unset($params['author']);
        } elseif (isset($params['year'])) {
            $path = sprintf('blog/archive/%04d', $params['year']);
            if (isset($params['month'])) {
                $path .= sprintf('/%02d', $params['month']);
            }
            unset($params['year'], $params['month']);
        }
        if ($page > 1) {
            $params['p'] = $page;
        }
        return ['_direct' => $path, '_query' => $params, '_nosid' => true];
    }

    public function getCategoryFilterUrl(string $urlKey): string
    {
        $params = $this->getListFilters();
        unset($params['cat'], $params['category_id']);
        if ($urlKey !== '') {
            $params['cat'] = $urlKey;
        }
        return $this->getUrl('', $this->listRoute($params));
    }

    public function getTagFilterUrl(string $urlKey): string
    {
        $params = $this->getListFilters();
        unset($params['tag'], $params['tag_id']);
        if ($urlKey !== '') {
            $params['tag'] = $urlKey;
        }
        return $this->getUrl('', $this->listRoute($params));
    }

    public function getCategoryDescription(): string
    {
        $id = $this->getCategoryIdFilter();
        $category = $id ? $this->getActiveCategories()->getItemById($id) : null;
        return $category ? trim((string) $category->getData('description')) : '';
    }

    public function getTagDescription(): string
    {
        $id = $this->getTagIdFilter();
        $tag = $id ? $this->getActiveTags()->getItemById($id) : null;
        return $tag ? trim((string) $tag->getData('description')) : '';
    }

    /**
     * Active filter intro (category or tag description).
     */
    public function getFilterDescription(): string
    {
        $cat = $this->getCategoryDescription();
        if ($cat !== '') {
            return $cat;
        }
        return $this->getTagDescription();
    }

    public function getFilterHeading(): string
    {
        $categoryId = $this->getCategoryIdFilter();
        $category = $categoryId ? $this->getActiveCategories()->getItemById($categoryId) : null;
        if ($category) {
            return (string) __('Category: %1', $category->getName());
        }
        $tagId = $this->getTagIdFilter();
        $tag = $tagId ? $this->getActiveTags()->getItemById($tagId) : null;
        if ($tag) {
            return (string) __('Tag: %1', $tag->getName());
        }
        $authorKey = $this->getAuthorKeyFilter();
        if ($authorKey !== '') {
            $label = str_replace('-', ' ', $authorKey);
            return (string) __('Author: %1', $label);
        }
        $year = $this->getYearFilter();
        if ($year !== null) {
            $month = $this->getMonthFilter();
            if ($month !== null) {
                try {
                    $label = (new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)))->format('F Y');
                } catch (\Exception $e) {
                    $label = sprintf('%04d-%02d', $year, $month);
                }
                return (string) __('Archive: %1', $label);
            }
            return (string) __('Archive: %1', (string) $year);
        }
        return '';
    }

    /**
     * @return bool
     */
    public function hasPager(): bool
    {
        return $this->getLastPageNumber() > 1;
    }

    /**
     * @param Post $post
     * @return string
     */
    public function getPostUrl(Post $post): string
    {
        $urlKey = (string) $post->getUrlKey();
        if ($urlKey !== '') {
            return $this->getUrl('', ['_direct' => 'blog/' . $urlKey, '_nosid' => true]);
        }

        return $this->getUrl('blog/post/view', ['id' => (int) $post->getId(), '_nosid' => true]);
    }

    /**
     * @param Post $post
     * @param int $length
     * @return string
     */
    public function getExcerpt(Post $post, int $length = 200): string
    {
        $manual = trim((string) $post->getExcerpt());
        if ($manual !== '') {
            return $manual;
        }
        $text = trim(preg_replace('/\s+/', ' ', strip_tags((string) $post->getContent())) ?? '');
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            if (mb_strlen($text) <= $length) {
                return $text;
            }
            return rtrim(mb_substr($text, 0, $length)) . '…';
        }

        if (strlen($text) <= $length) {
            return $text;
        }
        return rtrim(substr($text, 0, $length)) . '...';
    }

    /**
     * @param Post $post
     * @return string
     */
    public function getFeaturedImageUrl(Post $post): string
    {
        return $this->imageUploader->resolveUrl($post->getFeaturedImage() ? (string) $post->getFeaturedImage() : null);
    }

    /**
     * @return array{width:?int,height:?int}
     */
    public function getFeaturedImageDimensions(Post $post): array
    {
        return $this->imageUploader->getImageDimensions(
            $post->getFeaturedImage() ? (string) $post->getFeaturedImage() : null
        );
    }

    /**
     * @return string
     */
    public function getRssUrl(): string
    {
        $params = [];
        $cat = $this->getCategoryKeyFilter();
        if ($cat !== '') {
            $params['category'] = $cat;
        }
        $tag = $this->getTagKeyFilter();
        if ($tag !== '') {
            $params['tag'] = $tag;
        }
        $author = $this->getAuthorKeyFilter();
        if ($author !== '') {
            $params['author'] = $author;
        }
        $year = $this->getYearFilter();
        if ($year !== null) {
            $params['year'] = $year;
            $month = $this->getMonthFilter();
            if ($month !== null) {
                $params['month'] = $month;
            }
        }
        $sort = $this->getListSort();
        if ($sort !== '' && $sort !== 'newest') {
            $params['sort'] = $sort;
        }
        return $this->getUrl('blog/rss/feed', $params);
    }

    /**
     * Canonical URL for the current list/filter view.
     */
    public function getCanonicalUrl(): string
    {
        return $this->getUrl('', $this->canonicalRoute());
    }

    private function canonicalRoute(): array
    {
        $filters = $this->getListFilters();
        unset($filters['sort']);
        return $this->listRoute($filters, $this->getCurrentPage());
    }

    public function getHreflangPath(): string
    {
        $route = $this->canonicalRoute();
        $query = http_build_query($route['_query'], '', '&', PHP_QUERY_RFC3986);
        return $route['_direct'] . ($query !== '' ? '?' . $query : '');
    }

    /**
     * @return array<int, array{hreflang:string,href:string}>
     */
    public function getHreflangLinks(): array
    {
        return $this->hreflangBuilder->buildForPath($this->getHreflangPath(), null);
    }

    public function isLazyLoadImagesEnabled(): bool
    {
        return $this->config->isLazyLoadImagesEnabled();
    }

    /**
     * rel=prev / rel=next for multi-page list views.
     *
     * @return array<int, array{rel:string,href:string}>
     */
    public function getPaginationLinkRels(): array
    {
        if (!$this->hasPager()) {
            return [];
        }
        $links = [];
        $current = $this->getCurrentPage();
        $last = $this->getLastPageNumber();
        if ($current > 1) {
            $links[] = [
                'rel' => 'prev',
                'href' => $this->getPageUrl($current - 1),
            ];
        }
        if ($current < $last) {
            $links[] = [
                'rel' => 'next',
                'href' => $this->getPageUrl($current + 1),
            ];
        }
        return $links;
    }

    /**
     * Optional FAQPage JSON-LD items for the list page.
     *
     * @return array<int, array{question:string,answer:string}>
     */
    public function getFaqItems(): array
    {
        if (!$this->config->isListFaqSchemaEnabled() || $this->getCurrentPage() !== 1 || $this->getListFilters()) {
            return [];
        }
        $items = $this->config->getListFaqSchemaItems();
        if ($items) {
            return $items;
        }
        $blog = $this->config->getBlogName();
        return [
            [
                'question' => (string) __('What is this blog?'),
                'answer' => (string) __(
                    '%1 is the store blog with articles, categories, and tags.',
                    $blog
                ),
            ],
            [
                'question' => (string) __('How do I find older posts?'),
                'answer' => (string) __(
                    'Use the pagination links at the bottom of the list, or filter by category, tag, or search.'
                ),
            ],
            [
                'question' => (string) __('Is there an RSS feed?'),
                'answer' => (string) __(
                    'Yes. Open the RSS feed link on the blog list page, or visit /blog/rss/feed/.'
                ),
            ],
        ];
    }

    public function getListPageTitle(): string
    {
        $title = $this->getFilterHeading() ?: $this->config->getListMetaTitle() ?: $this->config->getBlogName();
        return $this->getCurrentPage() > 1
            ? (string) __('%1 — Page %2', $title, $this->getCurrentPage())
            : $title;
    }

    public function getListPageDescription(): string
    {
        $description = ArticleText::plainText($this->getFilterDescription(), 200);
        if ($description !== '') {
            return $description;
        }
        $metaDescription = $this->config->getListMetaDescription();
        if ($metaDescription !== '') {
            return $metaDescription;
        }
        $heading = $this->getFilterHeading();
        if ($heading !== '') {
            return (string) __('Browse %1 on %2', $heading, $this->config->getBlogName());
        }
        return (string) __('Latest posts from %1', $this->config->getBlogName());
    }

    /**
     * Open Graph / Twitter meta for the blog list / filter pages.
     *
     * @return array<int, array{property?:string,name?:string,content:string}>
     */
    public function getSocialMetaTags(): array
    {
        $title = $this->getListPageTitle();
        $description = $this->getListPageDescription();
        $url = $this->getCanonicalUrl();
        $tags = [
            ['property' => 'og:type', 'content' => 'website'],
            ['property' => 'og:title', 'content' => $title],
            ['property' => 'og:description', 'content' => $description],
            ['property' => 'og:url', 'content' => $url],
            ['property' => 'og:site_name', 'content' => $this->config->getBlogName()],
            ['name' => 'twitter:card', 'content' => 'summary'],
            ['name' => 'twitter:title', 'content' => $title],
            ['name' => 'twitter:description', 'content' => $description],
        ];
        // First post featured image as list preview when available.
        foreach ($this->getPosts() as $post) {
            if (!RobotsPolicy::allowsIndexing($post->getData('meta_robots'))) {
                continue;
            }
            $image = $this->getFeaturedImageUrl($post);
            if ($image !== '') {
                $tags[] = ['property' => 'og:image', 'content' => $image];
                $tags[] = ['name' => 'twitter:image', 'content' => $image];
                break;
            }
        }
        return $tags;
    }

    /** Use the displayed collection and its original positions, even when a card opts out. */
    private function getStructuredListItems(): array
    {
        $position = ($this->getCurrentPage() - 1) * $this->getPageSize();
        $items = [];
        foreach ($this->getPosts() as $post) {
            ++$position;
            if (!RobotsPolicy::allowsDiscovery($post->getData('meta_robots'))) {
                continue;
            }
            $url = $this->getPostUrl($post);
            $items[] = [
                '@type' => 'ListItem',
                'position' => $position,
                'url' => $url,
                'item' => [
                    '@type' => 'BlogPosting',
                    '@id' => $url . '#article',
                    'url' => $url,
                    'headline' => (string) $post->getTitle(),
                ],
            ];
        }
        return $items;
    }

    public function getJsonLd(): string
    {
        if (!$this->config->allowsDiscovery() || $this->getSearchQuery() !== '') {
            return '';
        }
        $blogName = $this->config->getBlogName();
        $listUrl = $this->getUrl('', $this->listRoute([]));
        $pageUrl = $this->getCanonicalUrl();
        $breadcrumb = [
            '@type' => 'BreadcrumbList',
            '@id' => $pageUrl . '#breadcrumb',
            'itemListElement' => [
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
            ],
        ];
        $heading = $this->getFilterHeading();
        if ($heading !== '') {
            $breadcrumb['itemListElement'][] = [
                '@type' => 'ListItem',
                'position' => 3,
                'name' => $heading,
                'item' => $pageUrl,
            ];
        }

        $page = [
            '@type' => 'CollectionPage',
            '@id' => $pageUrl,
            'name' => $this->getListPageTitle(),
            'description' => $this->getListPageDescription(),
            'url' => $pageUrl,
            'breadcrumb' => ['@id' => $breadcrumb['@id']],
            'isPartOf' => [
                '@type' => 'Blog',
                '@id' => $listUrl . '#blog',
                'name' => $blogName,
                'url' => $listUrl,
            ],
        ];
        $locale = trim((string) $this->storeManager->getStore()->getConfig('general/locale/code'));
        if ($locale !== '') {
            $page['inLanguage'] = str_replace('_', '-', $locale);
        }
        $items = $this->getStructuredListItems();
        if ($items) {
            $page['mainEntity'] = [
                '@type' => 'ItemList',
                '@id' => $pageUrl . '#posts',
                'numberOfItems' => $this->getTotalCount(),
                'itemListElement' => $items,
            ];
        }
        $graph = [$page, $breadcrumb];

        $faqItems = $this->getFaqItems();
        if ($faqItems) {
            $entities = [];
            foreach ($faqItems as $item) {
                $q = trim((string) ($item['question'] ?? ''));
                $a = trim((string) ($item['answer'] ?? ''));
                if ($q === '' || $a === '') {
                    continue;
                }
                $entities[] = [
                    '@type' => 'Question',
                    'name' => $q,
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => $a,
                    ],
                ];
            }
            if ($entities) {
                $graph[] = [
                    '@type' => 'FAQPage',
                    '@id' => $pageUrl . '#faq',
                    'mainEntity' => $entities,
                ];
            }
        }

        $data = [
            '@context' => 'https://schema.org',
            '@graph' => $graph,
        ];
        return (string) json_encode(
            $data,
            JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );
    }

    /**
     * {@inheritdoc}
     */
    public function getIdentities()
    {
        $identities = [Post::CACHE_TAG];
        foreach ($this->getPosts() as $post) {
            $identities[] = Post::CACHE_TAG . '_' . $post->getId();
        }
        return array_unique($identities);
    }
}
