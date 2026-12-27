<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Discovery;

use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\Post;
use ThirdParty\BlogArticle\Model\PostFilter;
use ThirdParty\BlogArticle\Model\PublicationDate;
use ThirdParty\BlogArticle\Model\ResourceModel\Post\CollectionFactory;
use ThirdParty\BlogArticle\Model\UrlKeyGenerator;

/** Store-scoped, read-only projection shared by public discovery endpoints. */
class PublicArticles
{
    private const SUMMARY_LIMIT = 280;
    private const CONTENT_LIMIT = 24000;

    public function __construct(
        private CollectionFactory $collectionFactory,
        private PostFilter $filter,
        private StoreManagerInterface $storeManager,
        private UrlInterface $url
    ) {
    }

    /** @return list<array<string,string>> */
    public function latest(int $limit = 25): array
    {
        return $limit > 0 ? $this->collect(min(100, $limit)) : [];
    }

    /** @return list<array<string,string>> */
    public function search(string $query): array
    {
        $query = preg_replace('/^\s+|\s+$/u', '', $query) ?? '';
        $length = mb_strlen($query, 'UTF-8');
        return $length >= 2 && $length <= 100 ? $this->collect(8, $query) : [];
    }

    /** @return array<string,string|bool>|null */
    public function article(int $id): ?array
    {
        return $id > 0 ? ($this->collect(1, null, $id)[0] ?? null) : null;
    }

    private function collect(int $limit, ?string $query = null, ?int $id = null): array
    {
        try {
            $storeId = filter_var($this->storeManager->getStore()?->getId(), FILTER_VALIDATE_INT);
        } catch (\Exception) {
            return [];
        }
        // PostFilter deliberately leaves the collection unscoped for null and admin stores.
        if ($storeId === false || $storeId < 1) {
            return [];
        }

        $posts = $this->collectionFactory->create();
        $this->filter->applyActiveOnly($posts);
        $this->filter->applyPublishedOnly($posts);
        $this->filter->applyStoreId($posts, $storeId);
        // Exclude restricted posts before pagination, including mixed-case lists of directives.
        $posts->getSelect()->where(
            "LOWER(COALESCE(main_table.meta_robots, '')) NOT REGEXP ?",
            '(^|[,;[:space:]])(noindex|none|nosnippet|max-snippet[[:space:]]*:[[:space:]]*0+)([,;[:space:]]|$)'
        );
        if ($query !== null) {
            $this->filter->applySearch($posts, $query);
        }
        if ($id !== null) {
            $posts->addFieldToFilter('post_id', $id);
        }
        $this->filter->applyDefaultSort($posts);
        $posts->addFieldToSelect([
            'post_id', 'title', 'url_key', 'excerpt', 'content', 'author', 'meta_robots',
            'published_at', 'creation_time', 'update_time',
        ]);
        $posts->setPageSize($limit);

        $items = [];
        foreach ($posts as $post) {
            $postId = (int) $post->getId();
            if ($postId <= 0 || ($id !== null && $id !== $postId)
                || !RobotsPolicy::allowsDiscovery($post->getData('meta_robots'))
            ) {
                continue;
            }
            $item = $this->project($post, $storeId, $id !== null);
            if ($item !== null) {
                $items[] = $item;
            }
            if (count($items) >= $limit) {
                break;
            }
        }
        return $items;
    }

    private function project(Post $post, int $storeId, bool $withContent): ?array
    {
        $title = ArticleText::plainText((string) $post->getTitle(), 255);
        $key = trim((string) $post->getUrlKey());
        $params = ['_nosid' => true, '_scope' => $storeId];
        $direct = preg_match('/^[\p{L}\p{N}][\p{L}\p{N}._-]*$/uD', $key)
            && !in_array(strtolower($key), UrlKeyGenerator::RESERVED, true);
        $url = $direct
            ? $this->url->getUrl('', ['_direct' => 'blog/' . rawurlencode($key)] + $params)
            : $this->url->getUrl('blog/post/view', ['id' => (int) $post->getId()] + $params);
        if ($title === '' || !preg_match('~^https?://[^/\s]+/~i', $url)) {
            return null;
        }

        $summary = ArticleText::plainText((string) $post->getExcerpt(), self::SUMMARY_LIMIT);
        $content = '';
        if ($withContent || $summary === '') {
            $content = ArticleText::visibleContent((string) $post->getContent());
            if ($summary === '') {
                $summary = ArticleText::oneLine($content, self::SUMMARY_LIMIT);
            }
        }
        $item = array_filter([
            'title' => $title,
            'url' => $url,
            'summary' => $summary,
            'author' => ArticleText::plainText((string) $post->getAuthor(), 255) ?: null,
            'date_published' => self::date($post->getPublishedAt()) ?? self::date($post->getCreationTime()),
            'date_modified' => self::date($post->getUpdateTime()),
        ], static fn ($value) => $value !== null);
        if (isset($item['date_modified'], $item['date_published']) && $item['date_modified'] < $item['date_published']) {
            unset($item['date_modified']);
        }
        if ($withContent) {
            $item['content_text'] = mb_substr($content, 0, self::CONTENT_LIMIT, 'UTF-8');
            $item['truncated'] = mb_strlen($content, 'UTF-8') > self::CONTENT_LIMIT;
        }
        return $item;
    }

    private static function date(?string $value): ?string
    {
        try {
            $date = PublicationDate::normalize((string) $value);
        } catch (\InvalidArgumentException) {
            return null;
        }
        return $date === null ? null : str_replace(' ', 'T', $date) . 'Z';
    }
}
