<?php
declare(strict_types=1);

use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use ThirdParty\BlogArticle\Block\Article;
use ThirdParty\BlogArticle\Block\Post\View;
use ThirdParty\BlogArticle\Model\Config;
use ThirdParty\BlogArticle\Model\Discovery\RobotsPolicy;
use ThirdParty\BlogArticle\Model\Post;

trait StructuredDataUrls
{
    public function getBaseUrl(): string
    {
        return 'https://shop.example/';
    }

    public function getUrl($route = '', $params = []): string
    {
        $path = $params['_direct'] ?? ($route . '/id/' . $params['id']);
        $query = http_build_query($params['_query'] ?? []);
        if (empty($params['_nosid'])) {
            $query .= '&SID=session';
        }
        return $this->getBaseUrl() . $path . ($query === '' ? '' : '?' . $query);
    }
}

final class BlogStructuredDataTest extends TestCase
{
    private function configure(Article|View $block, string $storeRobots = 'INDEX,FOLLOW'): void
    {
        $config = $this->createMock(Config::class);
        $config->method('getBlogName')->willReturn('Journal');
        $config->method('getDefaultRobots')->willReturn($storeRobots);
        $config->method('allowsDiscovery')->willReturn(RobotsPolicy::allowsDiscovery($storeRobots));
        $config->method('isListFaqSchemaEnabled')->willReturn(true);
        $config->method('getListFaqSchemaItems')->willReturn([['question' => 'Why?', 'answer' => 'Because.']]);
        $stores = new class implements StoreManagerInterface {
            public function getStore() { return $this; }
            public function getConfig($key) { return $key === 'general/locale/code' ? 'ko_KR' : null; }
        };
        $class = $block instanceof Article ? Article::class : View::class;
        (new ReflectionProperty($class, 'config'))->setValue($block, $config);
        (new ReflectionProperty($class, 'storeManager'))->setValue($block, $stores);
    }

    private function listing(array $rows, int $page = 1, array $filters = []): Article
    {
        $block = new class($rows, $page, $filters) extends Article {
            use StructuredDataUrls;

            public function __construct(private array $rows, private int $page, private array $filters) {}
            public function getPosts(): array { return $this->rows; }
            public function getCurrentPage(): int { return $this->page; }
            public function getPageSize(): int { return 5; }
            public function getTotalCount(): int { return 5 * ($this->page - 1) + count($this->rows); }
            public function getListFilters(): array { return $this->filters; }
            public function getSearchQuery(): string { return $this->filters['q'] ?? ''; }
            public function getFilterHeading(): string { return $this->filters['cat'] ?? ''; }
            public function getFilterDescription(): string { return ''; }
        };
        $this->configure($block);
        return $block;
    }

    private function detail(?Post $row, bool $preview = false): View
    {
        $block = new class($row, $preview) extends View {
            use StructuredDataUrls;

            public function __construct(private ?Post $row, private bool $preview) {}
            public function getPost(): ?Post { return $this->row; }
            public function isPreviewMode(): bool { return $this->preview; }
            public function getCategoryName(): string { return 'Objects'; }
            public function getCategoryUrl(): string { return 'https://shop.example/blog/category/objects'; }
            public function getTags(): array { return [['name' => 'Wood'], ['name' => '나무']]; }
            public function getFeaturedImageUrl(): string { return 'https://shop.example/cover.jpg'; }
        };
        $this->configure($block);
        return $block;
    }

    private function graph(Article|View $block): array
    {
        $json = $block->getJsonLd();
        $this->assertStringNotContainsString('<', $json);
        $this->assertStringNotContainsString('SID=', $json);
        return json_decode($json, true, 512, JSON_THROW_ON_ERROR)['@graph'];
    }

    public function testListKeepsPageOffsetAndVisibleOrderingWithoutExposingOptOuts(): void
    {
        $row = new Post(['id' => 7, 'url_key' => 'oak', 'title' => '나무 </script>']);
        $block = $this->listing([
            $row,
            new Post(['id' => 8, 'title' => 'Restricted', 'meta_robots' => 'noINDEX, follow']),
            new Post(['id' => 9, 'title' => 'No key']),
            new Post(['id' => 10, 'title' => 'Restricted', 'meta_robots' => 'NOSNIPPET']),
        ], 2, ['cat' => 'objects', 'sort' => 'oldest']);
        [$page, $breadcrumb] = $this->graph($block);
        $this->assertSame('https://shop.example/blog/category/objects?p=2', $page['@id']);
        $this->assertSame('CollectionPage', $page['@type']);
        $this->assertSame('ko-KR', $page['inLanguage']);
        $this->assertSame($breadcrumb['@id'], $page['breadcrumb']['@id']);
        $list = $page['mainEntity'];
        $this->assertSame('ItemList', $list['@type']);
        $this->assertSame(9, $list['numberOfItems']);
        $this->assertSame([6, 8], array_column($list['itemListElement'], 'position'));
        $this->assertSame('https://shop.example/blog/post/view/id/9', $list['itemListElement'][1]['url']);
        $this->assertStringNotContainsString('Restricted', $block->getJsonLd());
        $this->assertSame($this->graph($this->detail($row))[0]['@id'], $list['itemListElement'][0]['item']['@id']);
    }

    public function testFaqMatchesUnfilteredFirstPageAndSearchIsNotIndexed(): void
    {
        $front = $this->listing([]);
        $graph = $this->graph($front);
        $this->assertArrayNotHasKey('mainEntity', $graph[0]);
        $this->assertSame('FAQPage', $graph[2]['@type']);
        $this->assertSame($front->getFaqItems()[0]['question'], $graph[2]['mainEntity'][0]['name']);
        $this->assertSame([], $this->listing([], 2)->getFaqItems());
        $this->assertSame([], $this->listing([], 1, ['cat' => 'objects'])->getFaqItems());
        $this->assertSame('', $this->listing([], 1, ['q' => '0'])->getJsonLd());
    }

    public function testPostHasCanonicalIdentityAndOnlyValidUtcDates(): void
    {
        $post = new Post([
            'id' => 7, 'url_key' => 'oak', 'title' => '</script> 나무', 'author' => 'Mina Park',
            'creation_time' => '2024-02-29 12:01:05', 'published_at' => '2024-03-01 12:00:00',
            'update_time' => '2024-03-02 10:00:00',
        ]);
        [$story, $crumbs] = $this->graph($this->detail($post));
        $this->assertContains('BlogPosting', $story['@type']);
        $this->assertContains('Article', $story['@type']);
        $this->assertSame('https://shop.example/blog/oak#article', $story['@id']);
        $this->assertSame($story['url'], $story['mainEntityOfPage']['@id']);
        $this->assertSame($crumbs['@id'], $story['mainEntityOfPage']['breadcrumb']['@id']);
        $this->assertSame($post->getTitle(), $story['headline']);
        $this->assertSame('ko-KR', $story['inLanguage']);
        $this->assertSame('Objects', $story['articleSection']);
        $this->assertSame('Wood, 나무', $story['keywords']);
        $this->assertSame('Mina Park', $story['author']['name']);
        $this->assertSame('2024-03-01T12:00:00+00:00', $story['datePublished']);
        $this->assertSame('2024-03-02T10:00:00+00:00', $story['dateModified']);

        $post->setPublishedAt(null)->setUpdateTime('2024-02-31 10:00:00');
        [$fallback] = $this->graph($this->detail($post));
        $this->assertSame('2024-02-29T12:01:05+00:00', $fallback['datePublished']);
        $this->assertArrayNotHasKey('dateModified', $fallback);
    }

    public function testRestrictedPostsNeverSupplyStructuredData(): void
    {
        foreach (['noIndex', ' NOFOLLOW , none ', 'NoSnippet', 'index, max-snippet : 0,follow'] as $value) {
            $this->assertFalse(RobotsPolicy::allowsDiscovery($value));
            $view = $this->detail(new Post(['meta_robots' => $value]));
            $this->assertFalse($view->isIndexable());
            $this->assertSame('', $view->getJsonLd());
        }
        foreach ([null, '', 'INDEX, NOFOLLOW', 'max-snippet:10', 'max-snippet:-1'] as $value) {
            $this->assertTrue(RobotsPolicy::allowsDiscovery($value));
        }
        $preview = $this->detail(new Post(['title' => 'Draft']), true);
        $this->assertSame('', $preview->getJsonLd());
        $this->assertSame([], $preview->getSocialMetaTags());
        $this->assertSame([], $this->detail(new Post(['meta_robots' => 'noindex']))->getSocialMetaTags());
        $this->assertSame('', $this->detail(null)->getJsonLd());
    }

    public function testStoreRestrictionsCannotBeRelaxedByPostOrListMetadata(): void
    {
        $post = new Post(['title' => 'Story', 'meta_robots' => 'INDEX,FOLLOW']);
        $list = $this->listing([$post]);
        $view = $this->detail($post);
        foreach (['NOINDEX,NOFOLLOW', 'NONE', 'NOSNIPPET', 'MAX-SNIPPET: 0'] as $storeRobots) {
            $this->configure($list, $storeRobots);
            $this->configure($view, $storeRobots);
            $this->assertSame('', $list->getJsonLd());
            $this->assertFalse($view->isIndexable());
            $this->assertSame('', $view->getJsonLd());
            $this->assertFalse(RobotsPolicy::allowsDiscovery($view->getRobotsContent()));
        }
        $this->configure($view, 'NOINDEX,FOLLOW');
        $post->setData('meta_robots', 'INDEX,NOFOLLOW');
        $this->assertSame('NOINDEX,NOFOLLOW', $view->getRobotsContent());
        $this->assertSame([], $view->getSocialMetaTags());
        $this->assertSame('NOINDEX,NOFOLLOW', RobotsPolicy::forPage('Index, nofollow', 'noindex,follow'));
        $this->assertSame('INDEX,FOLLOW,MAX-SNIPPET:0', RobotsPolicy::forPage('max-snippet:0', 'max-snippet:500'));
        $this->assertSame('INDEX,FOLLOW,NOSNIPPET', RobotsPolicy::forPage('nosnippet', 'max-snippet:60,nosnippet'));
    }
}
