<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class RelatedAndMediaFilesTest extends TestCase
{
    public function testRelatedAndMediaFilesExist(): void
    {
        $root = dirname(__DIR__, 2) . '/app/code/ThirdParty/BlogArticle';
        foreach ([
            '/Setup/Patch/Schema/AddFeaturedImageAndMeta.php',
            '/Model/Resolver/RelatedPosts.php',
            '/Block/Post/View.php',
        ] as $rel) {
            $this->assertFileExists($root . $rel);
        }
        $schema = file_get_contents($root . '/etc/schema.graphqls');
        $this->assertStringContainsString('related_posts', $schema);
        $this->assertStringContainsString('featured_image', $schema);
        $install = simplexml_load_file($root . '/etc/db_schema.xml');
        $post = $install->xpath("table[@name='thirdparty_blogarticle_post']")[0];
        self::assertCount(1, $post->xpath("column[@name='featured_image']"));
        self::assertCount(1, $post->xpath("column[@name='meta_title']"));
    }
}
