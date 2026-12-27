<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Analytics;

use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\ResourceConnection;

class Counters
{
    private const TABLE = 'thirdparty_blogarticle_analytics';

    public function __construct(private ResourceConnection $resource, private CollectionFactory $products)
    {
    }

    /** One atomic upsert per transition. No visitor, quote or order IDs enter the report. */
    public function increment(int $store, int $post, int $product, array $changes): void
    {
        $db = $this->resource->getConnection();
        $table = $db->quoteIdentifier($this->resource->getTableName(self::TABLE));
        $values = [
            $changes['impressions'] ?? 0, $changes['clicks'] ?? 0, $changes['carts'] ?? 0, $changes['orders'] ?? 0,
        ];
        $db->query(
            'INSERT INTO ' . $table . ' (event_day, store_id, post_id, product_id, impressions, clicks, carts, orders)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE'
            . ' impressions = impressions + ?, clicks = clicks + ?, carts = carts + ?, orders = orders + ?',
            [$changes['event_day'], $store, $post, $product, ...$values, ...$values]
        );
    }

    public function report(int $store, int $days): array
    {
        if ($store <= 0 || !in_array($days, [7, 30, 90], true)) {
            return [];
        }
        $db = $this->resource->getConnection();
        $query = $db->select()
            ->from(['a' => $this->resource->getTableName(self::TABLE)], [
                'post_id', 'product_id', 'impressions' => 'SUM(a.impressions)', 'clicks' => 'SUM(a.clicks)',
                'carts' => 'SUM(a.carts)', 'orders' => 'SUM(a.orders)',
            ])->joinLeft(
                ['p' => $this->resource->getTableName('thirdparty_blogarticle_post')],
                'a.post_id = p.post_id',
                ['title' => 'MAX(p.title)']
            )->where('a.store_id = ?', $store)
            ->where('a.event_day >= ?', gmdate('Y-m-d', time() - ($days - 1) * 86400))
            ->group(['a.post_id', 'a.product_id'])
            ->order(['impressions DESC', 'a.post_id ASC', 'a.product_id ASC'])
            ->limit(100);
        $rows = $db->fetchAll($query);
        if (!$rows) {
            return [];
        }
        // Resolve current SKUs after aggregation. Joining staged product versions could multiply totals.
        $products = $this->products->create()->setStoreId($store)
            ->addIdFilter(array_unique(array_column($rows, 'product_id')))
            ->addAttributeToSelect('sku');
        foreach ($rows as $i => $row) {
            $product = $products->getItemById((int) $row['product_id']);
            $rows[$i]['sku'] = $product ? (string) $product->getSku() : '';
        }
        return $rows;
    }
}
