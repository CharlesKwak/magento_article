<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class ExportAndStorefrontUxFilesTest extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__, 2) . '/app/code/ThirdParty/BlogArticle';
    }

    public function testExportAndUxFilesExist(): void
    {
        $root = $this->root();
        foreach ([
            '/Model/PostCsvExporter.php',
            '/Model/CommentCsvExporter.php',
            '/Model/TaxonomyCsvExporter.php',
            '/Console/Command/PostExportCommand.php',
            '/Console/Command/CommentExportCommand.php',
            '/Console/Command/CategoryExportCommand.php',
            '/Console/Command/TagExportCommand.php',
            '/Block/Post/View.php',
            '/Block/Article.php',
            '/view/frontend/templates/post/view.phtml',
            '/etc/di.xml',
            '/etc/module.xml',
        ] as $rel) {
            $this->assertFileExists($root . $rel, $rel);
        }
    }

    public function testExportAndUxWiring(): void
    {
        $root = $this->root();

        $postExport = file_get_contents($root . '/Console/Command/PostExportCommand.php');
        $this->assertStringContainsString('blogarticle:post:export', $postExport);

        $commentExport = file_get_contents($root . '/Console/Command/CommentExportCommand.php');
        $this->assertStringContainsString('blogarticle:comment:export', $commentExport);

        $catExport = file_get_contents($root . '/Console/Command/CategoryExportCommand.php');
        $this->assertStringContainsString('blogarticle:category:export', $catExport);

        $tagExport = file_get_contents($root . '/Console/Command/TagExportCommand.php');
        $this->assertStringContainsString('blogarticle:tag:export', $tagExport);

        $exporter = file_get_contents($root . '/Model/PostCsvExporter.php');
        $this->assertStringContainsString('HEADERS', $exporter);
        $this->assertStringContainsString('title', $exporter);

        $view = file_get_contents($root . '/Block/Post/View.php');
        $this->assertStringContainsString('addBreadcrumbs', $view);
        $this->assertStringContainsString('getShareLinks', $view);
        $this->assertStringContainsString('getReadingMinutes', $view);
        $this->assertStringContainsString('getNeighborPosts', $view);
        $this->assertStringContainsString('getTags', $view);
        $this->assertStringContainsString('getCategoryUrl', $view);

        $article = file_get_contents($root . '/Block/Article.php');
        $this->assertStringContainsString('breadcrumbs', $article);

        $templates = $root . '/view/frontend/templates/post/';
        $page = file_get_contents($templates . 'view.phtml');
        foreach (['body', 'share', 'navigation', 'related', 'comments'] as $name) {
            $this->assertStringContainsString("ThirdParty_BlogArticle::post/{$name}.phtml", $page);
            $this->assertFileExists($templates . $name . '.phtml');
        }
        $share = file_get_contents($templates . 'share.phtml');
        $this->assertStringContainsString('blog-share', $share);
        $this->assertStringContainsString('blog-copy-link', $share);
        $this->assertStringContainsString('blog-post-nav', file_get_contents($templates . 'navigation.phtml'));
        $this->assertStringContainsString('blog-reading-time', file_get_contents($templates . 'body.phtml'));

        $di = file_get_contents($root . '/etc/di.xml');
        $this->assertStringContainsString('PostExportCommand', $di);
        $this->assertStringContainsString('CommentExportCommand', $di);
        $this->assertStringContainsString('CategoryExportCommand', $di);
        $this->assertStringContainsString('TagExportCommand', $di);

        $module = file_get_contents($root . '/etc/module.xml');
        $this->assertStringContainsString('setup_version="2.33.0"', $module);
    }

    public function testModuleVersionIs290(): void
    {
        $composer = file_get_contents(dirname(__DIR__, 2) . '/composer.json');
        $this->assertStringContainsString('"version": "2.33.0"', $composer);
    }
}
