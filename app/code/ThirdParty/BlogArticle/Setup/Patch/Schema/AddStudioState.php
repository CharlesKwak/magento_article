<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Setup\Patch\Schema;

use Magento\Framework\DB\Ddl\Table;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\SchemaPatchInterface;

/**
 * Creates the per-post AI Editorial Studio state table idempotently.
 */
class AddStudioState implements SchemaPatchInterface
{
    public function __construct(private ModuleDataSetupInterface $setup)
    {
    }

    public function apply()
    {
        $db = $this->setup->getConnection();
        $name = $this->setup->getTable('thirdparty_blogarticle_studio_state');
        if ($db->isTableExists($name)) {
            return $this;
        }

        $table = $db->newTable($name)
            ->addColumn(
                'post_id',
                Table::TYPE_INTEGER,
                null,
                ['nullable' => false, 'unsigned' => true, 'primary' => true],
                'Post ID'
            )->addColumn(
                'brief_json',
                Table::TYPE_TEXT,
                '2M',
                ['nullable' => true],
                'Studio brief JSON'
            )->addColumn(
                'sitemap_json',
                Table::TYPE_TEXT,
                '2M',
                ['nullable' => true],
                'Studio sitemap JSON'
            )->addColumn(
                'wireframe_json',
                Table::TYPE_TEXT,
                '2M',
                ['nullable' => true],
                'Studio wireframe JSON'
            )->addColumn(
                'design_preset',
                Table::TYPE_TEXT,
                64,
                ['nullable' => false, 'default' => 'forma'],
                'Forma design preset ID'
            )->addColumn(
                'design_tokens_json',
                Table::TYPE_TEXT,
                '64k',
                ['nullable' => true],
                'Optional design token overrides JSON'
            )->addColumn(
                'agent_runs_json',
                Table::TYPE_TEXT,
                '2M',
                ['nullable' => true],
                'Bounded AI agent run history JSON'
            )->addColumn(
                'updated_at',
                Table::TYPE_TIMESTAMP,
                null,
                ['nullable' => false, 'default' => Table::TIMESTAMP_INIT_UPDATE],
                'Last updated timestamp'
            )->setComment('Per-post AI Editorial Studio state');

        $db->createTable($table);
        return $this;
    }

    public static function getDependencies(): array
    {
        return [AddArticleAnalytics::class];
    }

    public function getAliases(): array
    {
        return [];
    }
}
