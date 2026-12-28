<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Analytics;

use Magento\Framework\App\ResourceConnection;

/** Compare identical-length UTC windows for each article across all linked products. */
class Trends
{
    public function __construct(private ResourceConnection $resource)
    {
    }

    public function articles(int $store, int $days): array
    {
        if ($store <= 0 || !in_array($days, [7, 30, 90], true)) {
            return [];
        }
        $db = $this->resource->getConnection();
        $start = $db->quote(gmdate('Y-m-d', time() - ($days - 1) * 86400));
        $from = gmdate('Y-m-d', time() - (2 * $days - 1) * 86400);
        $current = "a.event_day >= $start";
        $metrics = ['post_id'];
        foreach (['clicks','impressions','carts','orders'] as $name) {
            $metrics[$name] = "SUM(IF($current, a.$name, 0))";
            $metrics['prior_' . $name] = "SUM(IF($current, 0, a.$name))";
        }
        $rows = $db->fetchAll($db->select()
            ->from(['a' => $this->resource->getTableName('thirdparty_blogarticle_analytics')], $metrics)
            ->joinInner(['p' => $this->resource->getTableName('thirdparty_blogarticle_post')],
                'p.post_id = a.post_id', ['title'])
            ->where('a.store_id = ?', $store)->where('a.event_day >= ?', $from)
            ->where('COALESCE(p.store_id, 0) IN (?)', [0, $store])->where('p.is_active = 1')
            ->where('(p.published_at IS NULL OR p.published_at <= UTC_TIMESTAMP())')
            ->group(['a.post_id','p.title'])->order(['prior_clicks DESC','a.post_id ASC'])->limit(100));
        foreach ($rows as &$row) {
            $row['change'] = (int) $row['clicks'] - (int) $row['prior_clicks'];
            $row['review'] = match (true) {
                $row['change'] < 0 => (string) __('Clicks fell. Review recommendations and stock.'),
                $row['clicks'] && !$row['carts'] => (string) __('Clicks without additions. Check options and availability.'),
                $row['impressions'] && !$row['clicks'] && !$row['carts'] => (string) __('Review product relevance and placement.'),
                default => ''
            };
        }
        unset($row);
        usort($rows, static fn ($a, $b) => $a['change'] <=> $b['change']);
        return $rows;
    }
}
