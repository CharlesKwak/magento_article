<?php
declare(strict_types=1);

use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use ThirdParty\BlogArticle\Model\Discovery\ArticleText;
use ThirdParty\BlogArticle\Model\Discovery\PublicArticles;
use ThirdParty\BlogArticle\Model\Post;
use ThirdParty\BlogArticle\Model\PostFilter;
use ThirdParty\BlogArticle\Model\ResourceModel\Post\Collection;
use ThirdParty\BlogArticle\Model\ResourceModel\Post\CollectionFactory;

final class PublicArticlesTest extends TestCase
{
    private function service(CollectionFactory $factory, ?int $store = 7): PublicArticles
    {
        $manager = new class ($store) implements StoreManagerInterface {
            public function __construct(private ?int $store) {}
            public function getStore() { return $this; }
            public function getId() { return $this->store; }
        };
        $url = $this->createMock(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(static function ($route, $args): string {
            self::assertTrue($args['_nosid']);
            self::assertSame(7, $args['_scope']);
            return 'https://shop.example/' . ($args['_direct'] ?? "$route/id/" . $args['id']);
        });
        return new PublicArticles($factory, new PostFilter(), $manager, $url);
    }

    private function catalog(array $rows, &$collection = null): PublicArticles
    {
        $collection = new class ($rows) extends Collection {
            public array $filters = [];
            public array $where = [];
            public array $order = [];
            public array $selected = [];
            public int $limit;

            public function __construct(array $rows)
            {
                foreach ($rows as $row) {
                    $this->_items[] = new Post($row + ['id' => 9, 'title' => 'Clay', 'url_key' => 'clay']);
                }
            }

            public function getSelect() { return $this; }
            public function addFieldToFilter($key, $condition) { $this->filters[] = [$key, $condition]; }
            public function addFieldToSelect($fields) { $this->selected = $fields; }
            public function setPageSize($size) { $this->limit = $size; }
            public function where($sql, $value) { $this->where[] = [$sql, $value]; }
            public function order($field) { $this->order[] = $field; return $this; }
        };
        $factory = $this->createMock(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);
        return $this->service($factory);
    }

    public function testInvalidQueriesIdsAndStoresDoNotLoadAnyPosts(): void
    {
        $factory = $this->createMock(CollectionFactory::class);
        $factory->expects(self::never())->method('create');
        $catalog = $this->service($factory);
        foreach (['', '   ', '　글　', str_repeat('글', 101), "\xff\xff"] as $query) {
            self::assertSame([], $catalog->search($query));
        }
        self::assertNull($catalog->article(0));
        self::assertNull($catalog->article(-7));
        self::assertSame([], $catalog->latest(0));
        foreach ([null, 0, -1] as $id) {
            $missing = $this->service($factory, $id);
            self::assertSame([], $missing->latest());
            self::assertSame([], $missing->search('clay'));
            self::assertNull($missing->article(9));
        }
    }

    public function testLatestScopesBeforePaginationAndOnlyReturnsPublicFields(): void
    {
        $catalog = $this->catalog([[
            'title' => '<b>Clay</b> &amp; linen',
            'author' => '<span>June</span>',
            'excerpt' => '<p>A&nbsp;plate.</p>',
            'content' => 'The full article',
            'meta_title' => 'Private field',
            'meta_robots' => null,
            'published_at' => '2025-07-02 03:04:05',
            'creation_time' => '2025-06-02 03:04:05',
            'update_time' => '2025-08-03 04:05:06',
        ]], $posts);
        self::assertSame([[
            'title' => 'Clay & linen',
            'url' => 'https://shop.example/blog/clay',
            'summary' => 'A plate.',
            'author' => 'June',
            'date_published' => '2025-07-02T03:04:05Z',
            'date_modified' => '2025-08-03T04:05:06Z',
        ]], $catalog->latest());
        self::assertSame(['is_active', 1], $posts->filters[0]);
        self::assertStringContainsString('published_at <= ?', $posts->where[0][0]);
        self::assertStringContainsString('store_id = ?', $posts->where[1][0]);
        self::assertSame(7, $posts->where[1][1]);
        self::assertStringContainsString("COALESCE(main_table.meta_robots, '')", $posts->where[2][0]);
        self::assertStringContainsString('noindex|none|nosnippet', $posts->where[2][1]);
        self::assertSame('main_table.post_id DESC', $posts->order[1]);
        self::assertNotContains('meta_title', $posts->selected);
        self::assertSame(25, $posts->limit);
    }

    public function testSearchUsesFullPostFilterAndBoundsUnicodeResults(): void
    {
        $catalog = $this->catalog(array_fill(0, 12, [
            'content' => str_repeat('흙', 290), 'excerpt' => ' <br> ', 'url_key' => '',
            'creation_time' => '2024-02-29 01:02:03', 'update_time' => '2026-02-29 01:02:03',
        ]), $posts);
        $results = $catalog->search('  도자%_　');
        self::assertCount(8, $results);
        self::assertSame(8, $posts->limit);
        self::assertContains('content', $posts->filters[1][0]);
        self::assertSame(['like' => '%도자\%\_%'], $posts->filters[1][1][0]);
        self::assertSame([
            'title' => 'Clay',
            'url' => 'https://shop.example/blog/post/view/id/9',
            'summary' => str_repeat('흙', 280),
            'date_published' => '2024-02-29T01:02:03Z',
        ], $results[0]);
        self::assertCount(8, $catalog->search(str_repeat('흙', 100)));
        self::assertCount(8, $catalog->search('도자'));
    }

    public function testRobotsRulesApplyToAllReadPaths(): void
    {
        foreach (['NoIndex,follow', 'none', 'index, NOSNIPPET', 'max-snippet: 00'] as $robots) {
            $catalog = $this->catalog([['meta_robots' => $robots]]);
            self::assertSame([], $catalog->latest());
            self::assertSame([], $catalog->search('clay'));
            self::assertNull($catalog->article(9));
        }
        self::assertNull($this->catalog([[]])->article(10));
        self::assertNull($this->catalog([])->article(9));
    }

    public function testArticlePreservesParagraphsAndCodeButItsMetadataStaysOnOneLine(): void
    {
        $catalog = $this->catalog([[
            'title' => "<b>Magento</b>\nindex_names",
            'author' => "June\nHan",
            'meta_robots' => 'INDEX, FOLLOW, max-snippet: 10',
            'content' => '<p>Use <code>store_id</code>.</p>' . "\n"
                . '<p>Then run<br>this:</p><pre><code>$store_id = $row[0];' . "\n"
                . '    return $store_id &lt; 5 &amp;&amp; $row-&gt;isActive();</code></pre>'
                . '<script>hidden()</script><p>{{block type="private"}}Done.</p>',
        ]]);
        $article = $catalog->article(9);
        self::assertSame('Magento index_names', $article['title']);
        self::assertSame('June Han', $article['author']);
        self::assertSame(
            "Use store_id.\n\nThen run\nthis:\n\n" . '$store_id = $row[0];' . "\n"
                . '    return $store_id < 5 && $row->isActive();' . "\n\nDone.",
            $article['content_text']
        );
        self::assertSame(
            'Use store_id. Then run this: $store_id = $row[0]; return $store_id < 5 && $row->isActive(); Done.',
            $article['summary']
        );
        self::assertSame($article['summary'], $catalog->latest()[0]['summary']);
    }

    public function testArticleTruncatesAfterExtractingVisibleText(): void
    {
        $catalog = $this->catalog([[
            'meta_robots' => '',
            'excerpt' => 'Short',
            'content' => '<style>body{}</style><p>' . str_repeat('한', 24001) . '</p>',
        ]], $posts);
        $article = $catalog->article(9);
        self::assertSame(['post_id', 9], $posts->filters[1]);
        self::assertSame(1, $posts->limit);
        self::assertSame('Short', $article['summary']);
        self::assertSame(str_repeat('한', 24000), $article['content_text']);
        self::assertTrue($article['truncated']);
        self::assertArrayNotHasKey('id', $article);
        self::assertFalse($this->catalog([['content' => str_repeat('한', 24000)]])->article(9)['truncated']);
    }

    public function testEarlierModificationTimeIsOmittedForAScheduledPost(): void
    {
        $article = $this->catalog([[
            'published_at' => '2025-11-28 09:00:00',
            'update_time' => '2025-11-22 08:12:00',
        ]])->article(9);
        self::assertArrayNotHasKey('date_modified', $article);
    }

    public function testPlainTextNeverExecutesTemplatesOrExposesHiddenContent(): void
    {
        $html = '<h2>오늘</h2><script>private</script><STYLE>private</STYLE><!-- private -->'
            . '<p hidden>private</p><p style="display: none">private</p><span aria-hidden="true">private</span>'
            . '<template>private</template><div data-nosnippet>private</div><noscript>private</noscript>'
            . '<p>Tea &amp; clay</p> {{widget type="private"}} [gallery ids="private"]'
            . ' &lt;script&gt;private&lt;/script&gt; **[more](https://example.org)**';
        self::assertSame('오늘 Tea & clay more', ArticleText::plainText($html));
        self::assertSame('안녕', ArticleText::plainText("안녕\n세계", 2));
    }
}
