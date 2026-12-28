<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Setup\Patch\Schema;

use Magento\Framework\DB\Ddl\Table;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\SchemaPatchInterface;
use ThirdParty\BlogArticle\Model\Digest\Subscriptions;

/** Support hosts still using legacy module setup. Declarative installations already own these tables. */
class AddDigest implements SchemaPatchInterface
{
    public function __construct(private ModuleDataSetupInterface $setup)
    {
    }

    public function apply()
    {
        $db = $this->setup->getConnection();
        $primary = ['nullable' => false, 'primary' => true];
        $required = ['nullable' => false];
        $number = $required + ['unsigned' => true];
        $zero = $number + ['default' => 0];
        $name = $this->setup->getTable(Subscriptions::TABLE);
        if (!$db->isTableExists($name)) {
            $table = $db->newTable($name)
                ->addColumn('subscription_key', Table::TYPE_TEXT, 64, $primary, 'Scoped address fingerprint')
                ->addColumn('store_id', Table::TYPE_SMALLINT, null, $number, 'Store ID')
                ->addColumn('category_id', Table::TYPE_INTEGER, null, $number, 'Topic ID')
                ->addColumn('contact', Table::TYPE_TEXT, null, $required, 'Encrypted email and unsubscribe token')
                ->addColumn('confirm_hash', Table::TYPE_TEXT, 64, ['nullable' => true], 'One time confirmation token hash')
                ->addColumn('remove_hash', Table::TYPE_TEXT, 64, $required, 'Unsubscribe token hash')
                ->addColumn('requested_at', Table::TYPE_INTEGER, null, $number, 'Consent request time UTC')
                ->addColumn('confirmed_at', Table::TYPE_INTEGER, null, $zero, 'Confirmation time UTC')
                ->addColumn('claimed_week', Table::TYPE_INTEGER, null, $zero, 'Last claimed UTC week boundary')
                ->setComment('Store and topic digest consent');
            foreach ([['confirm_hash'], ['remove_hash'], ['store_id', 'claimed_week']] as $columns) {
                $table->addIndex($db->getIndexName($name, $columns), $columns);
            }
            $db->createTable($table);
        }
        $limit = $this->setup->getTable(Subscriptions::LIMIT);
        if (!$db->isTableExists($limit)) {
            $db->createTable($db->newTable($limit)
                ->addColumn('bucket_key', Table::TYPE_TEXT, 64, $primary, 'Hourly sender or recipient fingerprint')
                ->addColumn('expires', Table::TYPE_INTEGER, null, $number, 'Expiry time UTC')
                ->addColumn('attempts', Table::TYPE_INTEGER, null, $number + ['default' => 1], 'Attempts in this hour')
                ->setComment('Short lived digest request limits'));
        }
        return $this;
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }
}
