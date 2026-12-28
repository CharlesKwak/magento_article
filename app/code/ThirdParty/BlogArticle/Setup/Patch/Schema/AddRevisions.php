<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Setup\Patch\Schema;

use Magento\Framework\DB\Ddl\Table;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\SchemaPatchInterface;

class AddRevisions implements SchemaPatchInterface
{
    public function __construct(private ModuleDataSetupInterface $setup)
    {
    }

    public function apply()
    {
        $db = $this->setup->getConnection();
        $name = $this->setup->getTable('thirdparty_blogarticle_revision');
        if (!$db->isTableExists($name)) {
            $id = ['nullable' => false, 'unsigned' => true];
            $date = ['nullable' => true, 'default' => null];
            $table = $db->newTable($name)
                ->addColumn('revision_id', Table::TYPE_INTEGER, null, $id + ['identity' => true, 'primary' => true], 'Revision ID')
                ->addColumn('post_id', Table::TYPE_INTEGER, null, $id, 'Post ID')
                ->addColumn('store_id', Table::TYPE_SMALLINT, null, $id, 'Original store ID or zero for all stores')
                ->addColumn('author_id', Table::TYPE_INTEGER, null, $id, 'Editor ID')
                ->addColumn('reviewer_id', Table::TYPE_INTEGER, null, ['unsigned' => true], 'Reviewer ID')
                ->addColumn('status', Table::TYPE_TEXT, 16, ['nullable' => false], 'Revision status')
                ->addColumn('base_hash', Table::TYPE_TEXT, 64, ['nullable' => false], 'Original state fingerprint')
                ->addColumn('snapshot_json', Table::TYPE_TEXT, '4M', ['nullable' => false], 'Revision fields and relationships')
                ->addColumn('created_at', Table::TYPE_TIMESTAMP, null, [
                    'nullable' => false, 'default' => Table::TIMESTAMP_INIT
                ], 'Creation time UTC')
                ->addColumn('publish_at', Table::TYPE_TIMESTAMP, null, $date, 'Scheduled time UTC')
                ->addColumn('published_at', Table::TYPE_TIMESTAMP, null, $date, 'Published time UTC')
                ->addIndex('BLOGARTICLE_REVISION_HISTORY', ['post_id', 'revision_id'])
                ->addIndex('BLOGARTICLE_REVISION_DUE', ['status', 'publish_at'])
                ->addForeignKey(
                    'BLOGARTICLE_REVISION_POST_FK',
                    'post_id',
                    $this->setup->getTable('thirdparty_blogarticle_post'),
                    'post_id',
                    Table::ACTION_CASCADE
                )->setComment('Editorial revisions');
            $db->createTable($table);
        }
        return $this;
    }

    public static function getDependencies(): array
    {
        return [AddStudioState::class];
    }

    public function getAliases(): array
    {
        return [];
    }
}
