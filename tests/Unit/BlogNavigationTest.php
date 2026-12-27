<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use ThirdParty\BlogArticle\Block\Article;
use ThirdParty\BlogArticle\Model\Config;
use ThirdParty\BlogArticle\Model\Category;
use ThirdParty\BlogArticle\Model\Tag;

class BlogNavigationTest extends TestCase
{
    private function article(array $params): Article
    {
        $article = new class($params) extends Article {
            public function __construct(private array $params) {}
            public function getRequest() { return $this; }
            public function getParam($key, $default = null) { return $this->params[$key] ?? $default; }
            public function getLastPageNumber(): int { return 10000; }
            public function getActiveCategories()
            {
                return [
                    new Category(['id' => 1, 'url_key' => 'tech']),
                    new Category(['id' => 2, 'url_key' => '1']),
                    new Category(['id' => 3, 'url_key' => '01']),
                ];
            }
            public function getActiveTags()
            {
                return [
                    new Tag(['id' => 10, 'url_key' => 'xml']),
                    new Tag(['id' => 11, 'url_key' => '01']),
                    new Tag(['id' => 12, 'url_key' => '1']),
                ];
            }
            public function getUrl($route, $params)
            {
                $query = http_build_query($params['_query'], '', '&', PHP_QUERY_RFC3986);
                return $params['_direct'] . ($query !== '' ? '?' . $query : '');
            }
        };
        $config = $this->createMock(Config::class);
        $config->method('getDefaultListSort')->willReturn('newest');
        (new ReflectionProperty(Article::class, 'config'))->setValue($article, $config);
        return $article;
    }

    public function testFilterChangesKeepOtherSelectionsAndResetPage(): void
    {
        $view = $this->article([
            'cat' => 'tech', 'tag' => 'xml', 'author' => 'lee', 'q' => 'A & B',
            'sort' => 'oldest', 'year' => 2024, 'month' => 2, 'p' => 3, 'preview' => 'discard',
        ]);
        $this->assertSame(
            'blog/category/news?tag=xml&author=lee&year=2024&month=2&q=A%20%26%20B&sort=oldest',
            $view->getCategoryFilterUrl('news')
        );
        $this->assertSame(
            'blog/tag/xml?author=lee&year=2024&month=2&q=A%20%26%20B&sort=oldest',
            $view->getCategoryFilterUrl('')
        );
        $this->assertSame(
            'blog/category/tech?author=lee&year=2024&month=2&q=A%20%26%20B&sort=oldest',
            $view->getTagFilterUrl('')
        );
        $this->assertSame(
            'blog/category/tech?tag=xml&author=lee&year=2024&month=2&q=A%20%26%20B&p=3',
            $view->getCanonicalUrl()
        );
        $this->assertSame($view->getCanonicalUrl(), $view->getHreflangPath());
        $this->assertStringEndsWith('&sort=oldest&p=4', $view->getPageUrl(4));
    }

    public function testPreservesNumericSlugsAndDiscardsUnknownKeys(): void
    {
        $view = $this->article(['cat' => '01', 'tag' => '1']);
        $this->assertSame(3, $view->getCategoryIdFilter());
        $this->assertSame(12, $view->getTagIdFilter());
        $this->assertSame('blog/category/01?tag=1', $view->getCanonicalUrl());
        $stale = $this->article(['cat' => 'removed', 'tag' => 'XML', 'p' => 2]);
        $this->assertSame('blog/tag/xml?p=2', $stale->getCanonicalUrl());
        $this->assertSame('blog/tag/xml?p=3', $stale->getPageUrl(3));
        $numeric = $this->article(['category_id' => 1, 'cat' => '01', 'tag' => 'deleted']);
        $this->assertSame('blog/?category_id=1', $numeric->getCanonicalUrl());
    }

    public function testExcessPageNumbersResolveToTheLastPage(): void
    {
        $view = $this->article(['p' => 10005]);
        $this->assertSame(10000, $view->getCurrentPage());
        $this->assertSame('blog/?p=10000', $view->getCanonicalUrl());
    }

    public function testPagerHasBoundedSizeAndDoesNotDropZeroSearch(): void
    {
        $view = $this->article(['q' => '0', 'p' => 5000]);
        $this->assertSame('blog/?q=0', $view->getPageUrl(1));
        $this->assertSame([1, 4999, 5000, 5001, 10000], $view->getVisiblePages());
        $this->assertSame([1, 2, 10000], $this->article([])->getVisiblePages());
        $this->assertSame([1, 9999, 10000], $this->article(['p' => 10000])->getVisiblePages());
    }
}
