<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
class MultiStoreUiFilesTest extends TestCase
{
    public function testMultiStoreAndUiFilesExist(): void
    {
        $root = dirname(__DIR__, 2) . '/app/code/ThirdParty/BlogArticle';
        $this->assertFileExists($root . '/Setup/Patch/Schema/AddStoreId.php');
        $this->assertFileExists($root . '/view/adminhtml/ui_component/blogarticle_post_listing.xml');
        $this->assertFileExists($root . '/Ui/Component/Listing/Column/PostActions.php');
        $this->assertFileExists($root . '/Controller/Adminhtml/Post/MassDelete.php');
        $this->assertFileExists($root . '/Model/Sitemap/ItemProvider/Posts.php');
        $schema = simplexml_load_file($root . '/etc/db_schema.xml');
        self::assertCount(1, $schema->xpath("table[@name='thirdparty_blogarticle_post']/column[@name='store_id']"));
    }
}
