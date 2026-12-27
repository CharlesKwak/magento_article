<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Setup\Patch\Schema;

use Magento\Framework\DB\Ddl\Table;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\SchemaPatchInterface;

/** Also support existing installations that used imperative schema setup. */
class AddArticleAnalytics implements SchemaPatchInterface
{
    public function __construct(private ModuleDataSetupInterface $setup)
    {
    }

    public function apply()
    {
        $db = $this->setup->getConnection();
        $name = $this->setup->getTable('thirdparty_blogarticle_analytics');
        if ($db->isTableExists($name)) {
            return $this;
        }
        $primary = ['nullable' => false, 'primary' => true];
        $counter = ['nullable' => false, 'unsigned' => true, 'default' => 0];
        $table = $db->newTable($name)
            ->addColumn('store_id', Table::TYPE_SMALLINT, null, $primary + ['unsigned' => true], 'Store ID')
            ->addColumn('event_day', Table::TYPE_DATE, null, $primary, 'UTC window start date')
            ->addColumn('post_id', Table::TYPE_INTEGER, null, $primary + ['unsigned' => true], 'Post ID')
            ->addColumn('product_id', Table::TYPE_INTEGER, null, $primary + ['unsigned' => true], 'Product ID')
            ->addColumn('impressions', Table::TYPE_INTEGER, null, $counter, 'Product impressions')
            ->addColumn('clicks', Table::TYPE_INTEGER, null, $counter, 'Product link clicks')
            ->addColumn('carts', Table::TYPE_INTEGER, null, $counter, 'Cart additions')
            ->addColumn('orders', Table::TYPE_INTEGER, null, $counter, 'Assisted orders')
            ->setComment('Daily blog commerce analytics');
        $db->createTable($table);
        return $this;
    }

    public static function getDependencies(): array
    {
        return [AddViewCountAndProductLink::class];
    }

    public function getAliases(): array
    {
        return [];
    }
}
