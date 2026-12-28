<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class AdminCrudFilesTest extends TestCase
{
    public function testAdminCrudAndDataPatchFilesExist(): void
    {
        $root = dirname(__DIR__, 2) . '/app/code/ThirdParty/BlogArticle';

        $paths = [
            $root . '/Controller/Adminhtml/Post/NewAction.php',
            $root . '/Controller/Adminhtml/Post/Edit.php',
            $root . '/Controller/Adminhtml/Post/Save.php',
            $root . '/Controller/Adminhtml/Post/Delete.php',
            $root . '/Block/Adminhtml/Post/Edit.php',
            $root . '/view/adminhtml/layout/blogarticle_post_edit.xml',
            $root . '/view/adminhtml/templates/post/edit.phtml',
            $root . '/Setup/Patch/Data/AddSampleBlogPosts.php',
            $root . '/Setup/Patch/Data/BackfillUrlKeysAndStatus.php',
            $root . '/Setup/Patch/Schema/AddUrlKeyAndStatusColumns.php',
            $root . '/Model/PostFactory.php',
            $root . '/Model/UrlKeyGenerator.php',
            $root . '/Controller/Post/View.php',
            $root . '/Block/Post/View.php',
            $root . '/view/frontend/layout/blog_post_view.xml',
            $root . '/view/frontend/templates/post/view.phtml',
            $root . '/etc/adminhtml/di.xml',
        ];

        foreach ($paths as $path) {
            $this->assertFileExists($path, 'Missing: ' . $path);
        }
    }

    public function testDeclarativeSchemaDefinesLegacyTablesAndKeys(): void
    {
        $path = dirname(__DIR__, 2) . '/app/code/ThirdParty/BlogArticle/etc/db_schema.xml';
        $schema = simplexml_load_file($path);
        self::assertNotFalse($schema);
        foreach (['category', 'tag', 'post', 'post_tag', 'comment'] as $name) {
            $tables = $schema->xpath("table[@name='thirdparty_blogarticle_$name']");
            self::assertCount(1, $tables, $name);
            $table = $tables[0];
            $keys = $name === 'post_tag' ? ['post_id', 'tag_id'] : [$name . '_id'];
            $columns = $table->xpath("constraint[@referenceId='PRIMARY']/column/@name");
            self::assertSame($keys, array_map('strval', $columns), $name);
            if (in_array($name, ['category', 'tag', 'post'], true)) {
                self::assertCount(1, $table->xpath("column[@name='is_active' and @default='1']"));
                self::assertCount(1, $table->xpath("column[@name='url_key']"));
                self::assertCount(1, $table->xpath("constraint[@xsi:type='unique']/column[@name='url_key']"));
            }
        }
    }
}
