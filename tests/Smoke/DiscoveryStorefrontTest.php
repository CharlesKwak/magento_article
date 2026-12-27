<?php
declare(strict_types=1);

use Magento\Framework\App\Action\Forward;
use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Template\Context;
use PHPUnit\Framework\TestCase;
use ThirdParty\BlogArticle\Block\{Article, Discovery};
use ThirdParty\BlogArticle\Block\Post\View;
use ThirdParty\BlogArticle\Controller\Router;
use ThirdParty\BlogArticle\Model\{CategoryFactory, Config, Post, PostFactory, PostVisibility, TagFactory};
use ThirdParty\BlogArticle\Model\Discovery\Links;

final class DiscoveryStorefrontTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../app/code/ThirdParty/BlogArticle/';

    public function testBlogIndexRewritesOnceAndBypassesPostLookup(): void
    {
        $actions = $this->createMock(ActionFactory::class);
        $forward = new stdClass();
        $actions->expects(self::once())->method('create')->with(Forward::class)->willReturn($forward);
        $posts = $this->createMock(PostFactory::class);
        $posts->expects(self::never())->method('create');
        $router = new Router(
            $actions,
            $posts,
            $this->createMock(CategoryFactory::class),
            $this->createMock(TagFactory::class),
            $this->createMock(PostVisibility::class)
        );
        $request = new class implements RequestInterface {
            public string $path = '/blog/llms.txt';
            public array $parts = [];
            public function getParam($key, $defaultValue = null) { return $defaultValue; }
            public function getPathInfo() { return $this->path; }
            public function setPathInfo($value) { $this->path = $value; return $this; }
            public function setModuleName($value) { $this->parts[] = $value; return $this; }
            public function setControllerName($value) { $this->parts[] = $value; return $this; }
            public function setActionName($value) { $this->parts[] = $value; return $this; }
            public function setAlias($key, $value) { return $this; }
        };
        self::assertSame($forward, $router->match($request));
        self::assertSame(['blog', 'discovery', 'llms'], $request->parts);
        self::assertSame('/blog/discovery/llms', $request->path);
        self::assertNull($router->match($request));
    }

    public function testLayoutsShareFeedLinksAndBrowserToolRegistration(): void
    {
        $root = self::ROOT . 'view/frontend/layout/';
        foreach (['blog_index_index', 'blog_post_view'] as $handle) {
            $xml = simplexml_load_file($root . $handle . '.xml');
            self::assertCount(1, $xml->xpath('/page/update[@handle="blogarticle_discovery"]'));
        }
        $layout = simplexml_load_file($root . 'blogarticle_discovery.xml');
        self::assertCount(1, $layout->xpath('//referenceBlock[@name="head.additional"]/block[@name="blog.discovery.links"]'));
        self::assertCount(1, $layout->xpath('//referenceContainer[@name="before.body.end"]/block[@name="blog.discovery.tools"]'));
        $defaults = simplexml_load_file(self::ROOT . 'etc/config.xml')->default->blogarticle->discovery;
        $admin = simplexml_load_file(self::ROOT . 'etc/adminhtml/system.xml');
        foreach (['feeds_enabled', 'webmcp_enabled'] as $key) {
            self::assertSame('1', (string) $defaults->{$key});
            self::assertCount(1, $admin->xpath("//group[@id='discovery']/field[@id='$key' and @showInStore='1']"));
        }
    }

    private function render(array $blocks, bool $preview = false, bool $feeds = true, bool $tools = true): string
    {
        $config = $this->createMock(Config::class);
        $config->method('isDiscoveryFeedsEnabled')->willReturn($feeds);
        $config->method('isWebMcpEnabled')->willReturn($tools);
        $url = $this->createMock(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(static function ($route, $params) {
            self::assertTrue($params['_nosid']);
            $path = $params['_direct'] ?? $route . '/';
            $query = isset($params['_query']) ? '?' . http_build_query($params['_query']) : '';
            return 'https://shop.example/ko/' . $path . $query;
        });
        $block = new class(new Context(), $config, new Links($url)) extends Discovery {
            public array $blocks;
            public bool $preview;
            public function getLayout() { return $this; }
            public function getBlock($name) { return $this->blocks[$name] ?? false; }
            public function getRequest() { return $this; }
            public function getParam($key) { return $this->preview && $key === 'preview' ? 'token' : null; }
            public function escapeUrl($url) { return htmlspecialchars($url, ENT_QUOTES); }
        };
        $block->blocks = $blocks;
        $block->preview = $preview;
        ob_start();
        include self::ROOT . 'view/frontend/templates/discovery/links.phtml';
        include self::ROOT . 'view/frontend/templates/discovery/tools.phtml';
        return trim(ob_get_clean());
    }

    public function testListHasSearchOnlyAndPublicDetailAddsCurrentPost(): void
    {
        $list = ['blog.article' => $this->createMock(Article::class)];
        $html = $this->render($list);
        self::assertStringContainsString('href="https://shop.example/ko/blog/llms.txt"', $html);
        self::assertStringContainsString('type="application/feed+json"', $html);
        self::assertStringContainsString('data-search-url="https://shop.example/ko/blog/discovery/search/"', $html);
        self::assertStringContainsString('{"ThirdParty_BlogArticle/js/blog-webmcp":{}}', $html);
        self::assertStringNotContainsString('text/markdown', $html);
        self::assertStringNotContainsString('data-article-url', $html);
        self::assertSame('', $this->render($list, preview: true));
        self::assertSame('', $this->render([]));

        $view = $this->createMock(View::class);
        $view->method('isIndexable')->willReturn(true);
        $view->method('getPost')->willReturn(new Post(['id' => 42]));
        $detail = ['blog.post.view' => $view];
        $html = $this->render($detail);
        self::assertStringContainsString('href="https://shop.example/ko/blog/discovery/markdown/?id=42"', $html);
        self::assertStringContainsString('data-article-url="https://shop.example/ko/blog/discovery/article/?id=42"', $html);
        self::assertStringNotContainsString('data-mage-init', $this->render($detail, tools: false));
        self::assertStringNotContainsString('<link', $this->render($detail, feeds: false));
        self::assertSame('', $this->render($detail, preview: true));
        $private = $this->createMock(View::class);
        $private->method('isIndexable')->willReturn(false);
        $private->expects(self::never())->method('getPost');
        self::assertSame('', $this->render(['blog.post.view' => $private]));
    }
}
