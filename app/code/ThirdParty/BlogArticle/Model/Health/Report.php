<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Health;

use Magento\Framework\App\ResourceConnection;
use ThirdParty\BlogArticle\Model\Config;
use ThirdParty\BlogArticle\Model\PostFilter;
use ThirdParty\BlogArticle\Model\ResourceModel\Post\CollectionFactory;

class Report
{
    private const SIZE = 20;

    public function __construct(
        private CollectionFactory $posts,
        private PostFilter $filter,
        private ResourceConnection $resource,
        private Inspection $inspection,
        private CatalogSnapshot $snapshot,
        private Config $config
    ) {
    }

    public function page(int $storeId, int $page, int $days, string $sku): array
    {
        if ($storeId < 1) {
            throw new \InvalidArgumentException('A storefront scope is required.');
        }
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName('thirdparty_blogarticle_post_product');
        $posts = $this->posts->create();
        $this->filter->applyStoreId($posts, $storeId);
        $this->filter->applyActiveOnly($posts);
        $this->filter->applyPublishedOnly($posts);
        if ($sku !== '') {
            $matched = $db->select()->from(['link' => $table], 'post_id')
                ->join(['p' => $this->resource->getTableName('catalog_product_entity')],
                    'p.entity_id = link.product_id', [])
                ->where('p.sku = ?', $sku);
            $posts->getSelect()->where('main_table.post_id IN (?)', $matched);
        }
        $total = (int) $posts->getSize();
        $pages = max(1, (int) ceil($total / self::SIZE));
        $page = min($pages, max(1, $page));
        $posts->setOrder('post_id', 'DESC')->setPageSize(self::SIZE)->setCurPage($page);
        $ids = [];
        foreach ($posts as $post) {
            $ids[] = (int) $post->getId();
        }
        $links = [];
        $all = [];
        if ($ids) {
            $select = $db->select()->from($table, ['post_id', 'product_id'])->where('post_id IN (?)', $ids);
            foreach ($db->fetchAll($select) as $row) {
                $id = (int) $row['product_id'];
                $links[(int) $row['post_id']][$id] = $id;
                $all[$id] = $id;
            }
        }
        $products = $this->snapshot->load(array_values($all), $storeId);
        $cutoff = time() - max(1, min($days, 3650)) * 86400;
        $storeAllows = $this->config->allowsDiscovery($storeId);
        $rows = [];
        $flagged = 0;
        foreach ($posts as $post) {
            $id = (int) $post->getId();
            $linked = array_intersect_key($products, $links[$id] ?? []);
            $issues = $this->inspection->inspect($post->getData(), $linked, $cutoff, $storeAllows);
            $flagged += $issues ? 1 : 0;
            $rows[] = [
                'id' => $id, 'title' => (string) $post->getTitle(),
                'updated' => $post->getUpdateTime() ?: $post->getCreationTime(),
                'products' => $linked, 'issues' => $issues
            ];
        }
        return compact('total', 'page', 'pages', 'rows', 'flagged');
    }
}
