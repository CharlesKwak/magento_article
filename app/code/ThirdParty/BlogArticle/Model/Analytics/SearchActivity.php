<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Analytics;

use Magento\Checkout\Model\Session;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/** Never copy search strings, session identifiers or customer data into reporting tables. */
class SearchActivity
{
    public const TABLE = 'thirdparty_blogarticle_search_daily';
    public const ENABLED = 'blogarticle/discovery_search/enabled';
    private const KEY = 'blog_article_search_window';
    private const MIN_VIEWS = 5;

    public function __construct(
        private ResourceConnection $resource,
        private Consent $consent,
        private Session $session,
        private StoreManagerInterface $stores,
        private ScopeConfigInterface $config
    ) {
    }

    public static function safeTerm(string $text): bool
    {
        return (bool) preg_match('/^(?=.{2,64}$)(?=.*\p{L})[\p{L}\p{M}\p{N} -]+$/uD', $text)
            && !preg_match('/(?:\p{N}[- ]*){5}/u', $text);
    }

    public function observe(int $query, string $event): void
    {
        if (!$this->consent->allowed() || !$this->config->isSetFlag(self::ENABLED, ScopeInterface::SCOPE_STORE)
            || $query < 1 || !in_array($event, ['view','product','guide'], true)) {
            return;
        }
        $now = time();
        $store = (int) $this->stores->getStore()->getId();
        $key = $store . '-' . $query;
        $history = (array) $this->session->getData(self::KEY);
        $history = array_filter($history, static fn ($row) => $row['time'] > $now - 1800);
        $previous = $history[$key] ?? null;
        if (($previous && ($previous['clicked'] || $event === 'view')) || (!$previous && count($history) >= 60)) {
            return;
        }
        $db = $this->resource->getConnection();
        $row = $db->fetchRow($db->select()->from($this->resource->getTableName('search_query'),
            ['query_text', 'num_results'])->where('query_id = ?', $query)->where('store_id = ?', $store));
        if (!$row || !self::safeTerm((string) $row['query_text'])) {
            return;
        }
        $table = $db->quoteIdentifier($this->resource->getTableName(self::TABLE));
        $stamp = $previous['time'] ?? $now;
        $values = [(int) !$previous, (int) (!$previous && (int) $row['num_results'] === 0),
            (int) ($event !== 'view'), (int) ($event === 'guide')];
        $db->query("INSERT INTO $table (store_id,event_day,query_id,views,empty_views,clicks,guides)"
            . ' VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE views=views+?, empty_views=empty_views+?,'
            . ' clicks=clicks+?, guides=guides+?', [$store, gmdate('Y-m-d', $stamp), $query, ...$values, ...$values]);
        $history[$key] = ['time' => $stamp, 'clicked' => $event !== 'view'];
        $this->session->setData(self::KEY, $history);
    }

    public function gaps(int $store, int $days): array
    {
        if ($store < 1 || !in_array($days, [7, 30, 90], true)) {
            return [];
        }
        $db = $this->resource->getConnection();
        $rows = $db->fetchAll($db->select()
            ->from(['a' => $this->resource->getTableName(self::TABLE)], [
                'query_id', 'views' => 'SUM(a.views)', 'empty_views' => 'SUM(a.empty_views)',
                'ignored' => 'SUM(a.views - a.clicks)', 'guides' => 'SUM(a.guides)'
            ])->joinInner(['q' => $this->resource->getTableName('search_query')],
                'q.query_id = a.query_id AND q.store_id = a.store_id', ['query_text'])
            ->where('a.store_id = ?', $store)->where('a.event_day >= ?', gmdate('Y-m-d', time() - ($days - 1) * 86400))
            ->group(['a.query_id', 'q.query_text'])->having('SUM(a.views) >= ?', self::MIN_VIEWS)
            ->order(['ignored DESC','empty_views DESC','a.query_id ASC'])->limit(30));
        return array_values(array_filter($rows, static fn ($r) => self::safeTerm($r['query_text'])));
    }

    public function purge(): void
    {
        $this->resource->getConnection()->delete($this->resource->getTableName(self::TABLE),
            ['event_day < ?' => gmdate('Y-m-d', time() - 89 * 86400)]);
    }
}
