<?php
declare(strict_types=1);

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\UrlInterface;
use PHPUnit\Framework\TestCase;
use ThirdParty\BlogArticle\Controller\Discovery\{Article, Feed, Llms, Markdown, Search};
use ThirdParty\BlogArticle\Model\Config;
use ThirdParty\BlogArticle\Model\Discovery\{Documents, Links, PublicArticles};

final class DiscoveryRoutesTest extends TestCase
{
    private const POST = [
        'title' => '글 [1] & Tea',
        'url' => 'https://shop.example/ko/blog/tea',
        'summary' => 'A cup <tag> and *tea*.',
        'author' => 'Kim',
        'date_published' => '2025-03-24T01:00:00Z',
    ];

    private Config $config;
    private PublicArticles $articles;
    private Links $links;
    private string $robots = 'INDEX,FOLLOW';
    private array $disabled = [];

    protected function setUp(): void
    {
        $store = $this->createMock(ScopeConfigInterface::class);
        $store->method('getValue')->willReturnCallback(function ($path, $scope) {
            self::assertSame('store', $scope);
            return match ($path) {
                'design/search_engine_robots/default_robots' => $this->robots,
                Config::XML_PATH_BLOG_NAME => "Shop\n#Injected <script>hidden</script>",
            };
        });
        $store->method('isSetFlag')->willReturnCallback(function ($path, $scope) {
            self::assertSame('store', $scope);
            return !in_array($path, $this->disabled, true);
        });
        $this->config = new Config($store, $this->createMock(EncryptorInterface::class));
        $this->articles = $this->createMock(PublicArticles::class);
        $url = $this->createMock(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(static function ($route, $params) {
            self::assertTrue($params['_nosid']);
            $path = $params['_direct'] ?? $route . '/';
            $query = isset($params['_query']) ? '?' . http_build_query($params['_query']) : '';
            return 'https://shop.example/ko/' . $path . $query;
        });
        $this->links = new Links($url);
    }

    private function get(string $class, array $params = []): Raw
    {
        $request = $this->createMock(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(static fn ($key, $default = null) => $params[$key] ?? $default);
        $controller = new $class(
            $request,
            new RawFactory(),
            $this->config,
            $this->articles,
            new Documents($this->config, $this->links)
        );
        self::assertInstanceOf(HttpGetActionInterface::class, $controller);
        $response = $controller->execute();
        self::assertSame('no-store', $response->headers['Cache-Control']);
        self::assertSame('nosniff', $response->headers['X-Content-Type-Options']);
        return $response;
    }

    public function testIndexAndFeedPointToStoreSpecificHtmlWithoutSessionIds(): void
    {
        $this->articles->expects(self::exactly(2))->method('latest')->willReturn([self::POST]);
        $index = $this->get(Llms::class);
        self::assertSame('text/plain; charset=UTF-8', $index->headers['Content-Type']);
        self::assertStringStartsWith("# Shop \\#Injected\n\n> ", $index->body);
        self::assertStringNotContainsString('hidden', $index->body);
        self::assertStringContainsString('[글 \[1\] &amp; Tea](https://shop.example/ko/blog/tea)', $index->body);
        self::assertStringContainsString('A cup &lt;tag&gt; and \*tea\*.', $index->body);

        $feed = $this->get(Feed::class);
        self::assertSame('application/feed+json; charset=UTF-8', $feed->headers['Content-Type']);
        $data = json_decode($feed->body, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('https://jsonfeed.org/version/1.1', $data['version']);
        self::assertSame('https://shop.example/ko/blog/', $data['home_page_url']);
        self::assertSame('https://shop.example/ko/blog/discovery/feed/', $data['feed_url']);
        self::assertSame([[
            'id' => self::POST['url'], 'url' => self::POST['url'], 'title' => self::POST['title'],
            'content_text' => self::POST['summary'], 'authors' => [['name' => 'Kim']],
            'date_published' => self::POST['date_published'],
        ]], $data['items']);
    }

    public function testArticleFormatsServeLiteralTextAndPreserveTheCanonicalUrl(): void
    {
        $row = self::POST + ['content_text' => "First.\n\n# [fake](https://invalid/)\n<script>", 'truncated' => true];
        $this->articles->expects(self::exactly(2))->method('article')->with(7)->willReturn($row);
        $copy = $this->get(Markdown::class, ['id' => '7']);
        self::assertSame(200, $copy->status);
        self::assertSame('text/markdown; charset=UTF-8', $copy->headers['Content-Type']);
        self::assertSame('<https://shop.example/ko/blog/tea>; rel="canonical"', $copy->headers['Link']);
        self::assertStringContainsString("First.\n\n\\# \\[fake\\]", $copy->body);
        self::assertStringNotContainsString('<script>', $copy->body);
        self::assertStringContainsString('remaining text', $copy->body);
        $article = $this->get(Article::class, ['id' => 7]);
        self::assertSame('application/json; charset=UTF-8', $article->headers['Content-Type']);
        self::assertSame('noindex', $article->headers['X-Robots-Tag']);
        unset($row['summary']);
        self::assertSame($row, json_decode($article->body, true, 512, JSON_THROW_ON_ERROR));
    }

    public function testWebMcpSearchAndFeedSettingsAreIndependent(): void
    {
        $this->disabled = [Config::XML_PATH_DISCOVERY_FEEDS];
        self::assertSame(404, $this->get(Feed::class)->status);
        $this->articles->expects(self::once())->method('search')->with('도자기')->willReturn([self::POST]);
        $search = $this->get(Search::class, ['q' => '도자기']);
        self::assertSame(['items' => [self::POST]], json_decode($search->body, true, 512, JSON_THROW_ON_ERROR));
        self::assertSame('{"items":[]}', $this->get(Search::class, ['q' => ['test']])->body);
        $this->disabled = [Config::XML_PATH_WEBMCP];
        self::assertSame(404, $this->get(Search::class)->status);
        self::assertSame(200, $this->get(Feed::class)->status);
    }

    public function testPreviewDisabledAndStoreRestrictionsAvoidAllArticleLookups(): void
    {
        foreach (['search', 'article', 'latest'] as $method) {
            $this->articles->expects(self::never())->method($method);
        }
        foreach ([Article::class, Markdown::class, Search::class, Llms::class, Feed::class] as $class) {
            $params = ['id' => 7, 'q' => 'tea'];
            $this->robots = 'INDEX,FOLLOW';
            $this->disabled = [];
            self::assertSame(404, $this->get($class, ['preview' => 'draft'] + $params)->status);
            $this->disabled = [Config::XML_PATH_DISCOVERY_FEEDS, Config::XML_PATH_WEBMCP];
            self::assertSame(404, $this->get($class, $params)->status);
            $this->disabled = [];
            foreach (['NOINDEX,FOLLOW', 'none', 'NoSnippet', 'INDEX, max-snippet: 0'] as $robots) {
                $this->robots = $robots;
                self::assertSame(404, $this->get($class, $params)->status);
            }
        }
    }

    public function testInvalidAndUnavailableIdsReturnTheSameEmptyResponse(): void
    {
        $this->articles->expects(self::exactly(2))->method('article')->with(8)->willReturn(null);
        foreach ([Article::class, Markdown::class] as $class) {
            foreach ([null, false, [7], '-1', '0', '7e0', '7foo', '7.0', PHP_INT_MAX . '9', '8'] as $id) {
                $result = $this->get($class, ['id' => $id]);
                self::assertSame(404, $result->status);
                self::assertSame('', $result->body);
            }
        }
    }
}
