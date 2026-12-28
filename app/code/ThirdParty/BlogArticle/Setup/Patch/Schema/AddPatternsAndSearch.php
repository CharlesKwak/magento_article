<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Setup\Patch\Schema;

use Magento\Framework\DB\Ddl\Table;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\SchemaPatchInterface;
use ThirdParty\BlogArticle\Model\Analytics\SearchActivity;
use ThirdParty\BlogArticle\Model\Editorial\Studio\PatternLibrary;

class AddPatternsAndSearch implements SchemaPatchInterface
{
    public function __construct(private ModuleDataSetupInterface $setup)
    {
    }

    public function apply()
    {
        $db = $this->setup->getConnection();
        $required = ['nullable' => false, 'unsigned' => true];
        $key = $required + ['primary' => true];
        $name = $this->setup->getTable(PatternLibrary::TABLE);
        if (!$db->isTableExists($name)) {
            $db->createTable($db->newTable($name)
                ->addColumn('pattern_id', Table::TYPE_INTEGER, null, $key + ['identity' => true], 'Pattern ID')
                ->addColumn('store_id', Table::TYPE_SMALLINT, null, $required, 'Owning article scope')
                ->addColumn('label', Table::TYPE_TEXT, 100, ['nullable' => false], 'Pattern label')
                ->addColumn('version', Table::TYPE_INTEGER, null, $required + ['default' => 1], 'Pattern revision')
                ->addColumn('blocks_json', Table::TYPE_TEXT, '2M', ['nullable' => false], 'Normalized block list')
                ->addIndex('BLOGARTICLE_PATTERN_SCOPE_LABEL', ['store_id','label'], ['type' => 'unique'])
                ->setComment('Store view editorial patterns'));
        }
        $name = $this->setup->getTable(SearchActivity::TABLE);
        if (!$db->isTableExists($name)) {
            $table = $db->newTable($name)
                ->addColumn('store_id', Table::TYPE_SMALLINT, null, $key, 'Store view')
                ->addColumn('event_day', Table::TYPE_DATE, null, ['nullable' => false, 'primary' => true], 'UTC day')
                ->addColumn('query_id', Table::TYPE_INTEGER, null, $key, 'Magento search query ID');
            foreach (['views', 'empty_views', 'clicks', 'guides'] as $field) {
                $table->addColumn($field, Table::TYPE_INTEGER, null, $required + ['default' => 0], $field);
            }
            $db->createTable($table->setComment('Consented catalog search activity by native query'));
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
