<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
class RssAndUploadFilesTest extends TestCase
{
    public function testRssAndUploadFilesExist(): void
    {
        $root = dirname(__DIR__, 2) . '/app/code/ThirdParty/BlogArticle';
        $this->assertFileExists($root . '/Controller/Rss/Feed.php');
        $this->assertFileExists($root . '/Model/FeaturedImageUploader.php');
        $this->assertFileExists($root . '/Setup/Patch/Schema/AddExcerptAndPublishedAt.php');
        $schema = simplexml_load_file($root . '/etc/db_schema.xml');
        $post = $schema->xpath("table[@name='thirdparty_blogarticle_post']")[0];
        self::assertCount(1, $post->xpath("column[@name='excerpt']"));
        self::assertCount(1, $post->xpath("column[@name='published_at']"));
    }
}
