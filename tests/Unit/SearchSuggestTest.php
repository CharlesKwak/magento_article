<?php
declare(strict_types=1);

use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use ThirdParty\BlogArticle\Model\Config;
use ThirdParty\BlogArticle\Model\Post;
use ThirdParty\BlogArticle\Model\PostFilter;
use ThirdParty\BlogArticle\Model\ResourceModel\Post\Collection;
use ThirdParty\BlogArticle\Model\ResourceModel\Post\CollectionFactory;
use ThirdParty\BlogArticle\Model\SearchSuggest;

class SearchSuggestTest extends TestCase
{
    private function service(CollectionFactory $factory, bool $enabled = true): SearchSuggest
    {
        $config = $this->createMock(Config::class);
        $config->method('isAutocompleteEnabled')->willReturn($enabled);
        $storeManager = new class implements StoreManagerInterface {
            public function getStore() { return $this; }
            public function getId() { return 7; }
        };
        $url = $this->createMock(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(static fn ($route, $args) => '/' . $args['_direct']);
        return new SearchSuggest($factory, new PostFilter(), $storeManager, $url, $config);
    }

    public function testEmptyShortAndDisabledRequestsDoNotLoadPosts(): void
    {
        $factory = $this->createMock(CollectionFactory::class);
        $factory->expects(self::never())->method('create');
        $this->assertSame([], $this->service($factory)->suggest('   '));
        $this->assertSame([], $this->service($factory)->suggest(' 한 '));
        $this->assertSame([], $this->service($factory, false)->suggest('한글'));
    }

    public function testSuggestScopesVisibilityAndBoundsTheTitleQuery(): void
    {
        $collection = new class extends Collection {
            public array $fields = [];
            public array $where = [];
            public array $selected = [];
            public int $limit;

            public function __construct()
            {
                $this->_items[] = new Post(['title' => '한글', 'url_key' => 'ko']);
            }

            public function addFieldToFilter($field, $condition) { $this->fields[$field] = $condition; }
            public function addFieldToSelect($fields) { $this->selected = $fields; }
            public function setPageSize($limit) { $this->limit = $limit; }
            public function getSelect() { return $this; }
            public function order($field) { return $this; }
            public function where($sql, $value) { $this->where[] = [$sql, $value]; }
        };
        $factory = $this->createMock(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);
        $service = $this->service($factory);
        $items = $service->suggest('  한글%_  ', 90);
        $this->assertSame([['title' => '한글', 'url' => '/blog/ko']], $items);
        $this->assertSame(1, $collection->fields['is_active']);
        $this->assertSame(['like' => '%한글\%\_%'], $collection->fields['title']);
        $this->assertSame(['title', 'url_key'], $collection->selected);
        $this->assertStringContainsString('published_at <= ?', $collection->where[0][0]);
        $this->assertStringContainsString('store_id = ?', $collection->where[1][0]);
        $this->assertSame(7, $collection->where[1][1]);
        $this->assertSame(10, $collection->limit);
        $service->suggest(str_repeat('글', 100), 0);
        $this->assertSame(['like' => '%' . str_repeat('글', 64) . '%'], $collection->fields['title']);
        $this->assertSame(1, $collection->limit);
    }
}
