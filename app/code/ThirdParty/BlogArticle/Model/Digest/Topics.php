<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Digest;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\Config;
use ThirdParty\BlogArticle\Model\Discovery\ArticleText;
use ThirdParty\BlogArticle\Model\Discovery\RobotsPolicy;
use ThirdParty\BlogArticle\Model\Health\CatalogSnapshot;
use ThirdParty\BlogArticle\Model\PostFilter;
use ThirdParty\BlogArticle\Model\ResourceModel\Post\CollectionFactory;

class Topics
{
    public function __construct(
        private ScopeConfigInterface $scope,
        private StoreManagerInterface $stores,
        private Config $config,
        private ResourceConnection $resource,
        private CollectionFactory $posts,
        private PostFilter $filter,
        private CatalogSnapshot $catalog
    ) {
    }

    public function enabled(int $storeId): bool
    {
        return $storeId > 0 && $this->scope->isSetFlag('blogarticle/digest/enabled', ScopeInterface::SCOPE_STORE, $storeId)
            && $this->stores->getStore($storeId)->isActive() && $this->config->allowsDiscovery($storeId);
    }

    /** Only offer topics with public content in this store. */
    public function choices(int $storeId, ?int $category = null): array
    {
        if (!$this->enabled($storeId) || ($category !== null && $category < 1)) {
            return [];
        }
        $posts = $this->eligible($storeId, $category);
        $select = $posts->getSelect()->reset('columns')->distinct()
            ->columns(['topic.category_id', 'topic.name'])->order('topic.name ASC');
        return $this->resource->getConnection()->fetchPairs($select);
    }

    /** Rebuild the shortlist at delivery time. Never include prices, customer data or article HTML. */
    public function recommendations(int $storeId, int $category, int $end): array
    {
        if ($category < 1 || !$this->enabled($storeId)) {
            return [];
        }
        $posts = $this->eligible($storeId, $category);
        $date = 'COALESCE(main_table.published_at, main_table.creation_time)';
        $select = $posts->getSelect()->reset('columns')
            ->columns(['main_table.post_id', 'main_table.title', 'main_table.meta_robots', 'topic.name'])
            ->where($date . ' >= ?', gmdate('Y-m-d H:i:s', $end - Policy::WEEK_SECONDS))
            ->where($date . ' < ?', gmdate('Y-m-d H:i:s', $end))
            ->order(new \Zend_Db_Expr($date . ' DESC'))->order('main_table.post_id DESC')->limit(25);
        $db = $this->resource->getConnection();
        $rows = $db->fetchAll($select);
        if (!$rows) {
            return [];
        }
        $relation = $this->resource->getTableName('thirdparty_blogarticle_post_product');
        $links = $db->fetchAll($db->select()->from($relation, ['post_id', 'product_id'])
            ->where('post_id IN (?)', array_column($rows, 'post_id')));
        $catalog = $this->catalog->load(array_unique(array_map('intval', array_column($links, 'product_id'))), $storeId);
        $blocked = [];
        foreach ($links as $link) {
            $item = $catalog[$link['product_id']] ?? null;
            if (!$item || $item['problem'] !== null) {
                $blocked[$link['post_id']] = true;
            }
        }
        $result = [];
        foreach ($rows as $row) {
            $title = ArticleText::plainText((string) $row['title'], 255);
            if ($title === '' || isset($blocked[$row['post_id']]) || !RobotsPolicy::allowsDiscovery($row['meta_robots'])) {
                continue;
            }
            $result[] = ['title' => $title, 'id' => (int) $row['post_id'], 'topic' => $row['name']];
            if (count($result) === 3) {
                break;
            }
        }
        return $result;
    }

    private function eligible(int $storeId, ?int $category): \ThirdParty\BlogArticle\Model\ResourceModel\Post\Collection
    {
        $posts = $this->posts->create();
        $posts->getSelect()->where('main_table.is_active = 1');
        $this->filter->applyPublishedOnly($posts);
        $this->filter->applyStoreId($posts, $storeId);
        $posts->getSelect()->joinInner(
            ['topic' => $this->resource->getTableName('thirdparty_blogarticle_category')],
            'topic.category_id = main_table.category_id AND topic.is_active = 1',
            []
        )->where(
            "LOWER(COALESCE(main_table.meta_robots, '')) NOT REGEXP ?",
            '(^|[,;[:space:]])(noindex|none|nosnippet|max-snippet[[:space:]]*:[[:space:]]*0+)([,;[:space:]]|$)'
        );
        if ($category !== null) {
            $posts->getSelect()->where('main_table.category_id = ?', $category);
        }
        return $posts;
    }
}
