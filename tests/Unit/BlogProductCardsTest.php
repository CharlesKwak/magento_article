<?php
declare(strict_types=1);

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Config;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use ThirdParty\BlogArticle\Block\Post\{Products, View};
use ThirdParty\BlogArticle\Model\Catalog\StorefrontProducts;
use ThirdParty\BlogArticle\Model\Data\Post as PostData;
use ThirdParty\BlogArticle\Model\{Post, PostProductLink, PostTagLink, PostWriter};

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BlogProductCardsTest extends TestCase
{
    private ResourceConnection $storage;
    private PostProductLink $links;

    protected function setUp(): void
    {
        require_once __DIR__ . '/../fixtures/BlogCatalog.php';
        $this->storage = new ResourceConnection();
        $catalog = new class implements ProductRepositoryInterface {
            private const SKUS = [7 => '00123', 123 => 'BLUE', 91 => 'sku:A B,C;D%'];

            public function getById($id): Product
            {
                if (!isset(self::SKUS[$id])) {
                    throw new NoSuchEntityException('Missing');
                }
                return new Product(['id' => $id, 'sku' => self::SKUS[$id]]);
            }

            public function get($sku): Product
            {
                if ($sku === '91') {
                    throw new RuntimeException('Temporary catalog failure');
                }
                return $this->getById(array_search($sku, self::SKUS, true));
            }
        };
        $this->links = new PostProductLink($this->storage, $catalog);
    }

    public function testAdminLookupRequiresBothPermissionsAndBothWritersValidateBeforeSaving(): void
    {
        $module = dirname(__DIR__, 2) . '/app/code/ThirdParty/BlogArticle/';
        $picker = file_get_contents($module . 'Controller/Adminhtml/Post/ProductSearch.php');
        self::assertStringContainsString('HttpGetActionInterface', $picker);
        self::assertStringContainsString("ADMIN_RESOURCE = 'ThirdParty_BlogArticle::posts'", $picker);
        self::assertStringContainsString("parent::_isAllowed() && \$this->_authorization->isAllowed('Magento_Catalog::products')", $picker);
        self::assertStringContainsString("->setHeader('Cache-Control', 'no-store'", $picker);
        self::assertStringContainsString('->setPageSize(10)', $picker);
        foreach (['Controller/Adminhtml/Post/Save.php' => 'resolveProductIds', 'Model/PostRepository.php' => 'validateProductIds'] as $file => $validation) {
            $code = file_get_contents($module . $file);
            self::assertStringContainsString('->' . $validation . '(', $code);
            self::assertStringContainsString('$this->postWriter->save(', $code);
            self::assertLessThan(strpos($code, '$this->postWriter->save('), strpos($code, '->' . $validation . '('));
        }
    }

    public function testNumericSkuSurvivesAdminResaveAndExplicitApiIdsStayIds(): void
    {
        $this->links->setProductsFromInput(42, implode(',', $this->links->getProductSkusForPost(42)));
        self::assertSame([7], $this->storage->ids);
        self::assertSame([7, 123], $this->links->resolveProductIds('sku:00123, id:123;BLUE 00123'));
        self::assertSame([123], $this->links->resolveProductIds('123'));
        self::assertSame([123], $this->links->validateProductIds(['00123']));
        $token = PostProductLink::skuToken('sku:A B,C;D%');
        self::assertSame('sku:sku%3AA%20B%2CC%3BD%25', $token);
        self::assertSame([91], $this->links->resolveProductIds($token));
        $this->links->setProductsFromInput(42, '');
        self::assertSame([], $this->storage->ids);
    }

    public function testInvalidTokensAndStorageFailureLeaveAllPreviousLinksIntact(): void
    {
        foreach (['id:999999', 'BLUE,unknown', 'sku:123', '91', 'id:0', 'id:1e2', 'sku:', ',;;'] as $input) {
            try {
                $this->links->setProductsFromInput(42, $input);
                self::fail('Invalid reference was accepted');
            } catch (LocalizedException) {
                self::assertSame([7], $this->storage->ids);
            }
        }
        foreach (['12x', 0, -1, 1.5, false, '7e0', PHP_INT_MAX . '1'] as $bad) {
            try {
                (new PostData())->setProductIds([$bad]);
                self::fail('Product IDs must not be coerced');
            } catch (LocalizedException) {
                self::assertSame([7], $this->storage->ids);
            }
        }
        $post = new class extends Post {
            public function save() { return $this->setId(42); }
        };
        $writer = new PostWriter($this->storage, $this->createMock(PostTagLink::class), $this->links);
        $this->storage->fail = true;
        try {
            $writer->save($post, [], [123]);
            self::fail('Expected the simulated database error');
        } catch (RuntimeException $error) {
            self::assertSame('Failed to insert', $error->getMessage());
            self::assertSame([7], $this->storage->ids);
            self::assertSame([], $this->storage->snapshots);
        }
        $writer->save($post, [], null);
        self::assertSame([7], $this->storage->ids);
    }

    public function testStoreWebsiteDisabledStatusAndVisibilityAreEnforcedInOneCollection(): void
    {
        $products = new class extends ArrayObject {
            public array $calls = [];
            public function __call($method, $args) { $this->calls[] = [$method, $args]; return $this; }
        };
        foreach ([[1, 1, 2], [2, 2, 4], [3, 1, 1], [4, 1, 3], [5, 1, 4], [6, 1, 4]] as [$id, $status, $visibility]) {
            $products[] = new Product(compact('id', 'status', 'visibility'));
        }
        $manager = new class implements StoreManagerInterface {
            public function getStore($id) { return $this; }
            public function getWebsiteId() { return 12; }
        };
        $catalog = new StorefrontProducts(new CollectionFactory($products), $manager, new Config(), new Visibility());
        self::assertSame([], $catalog->load([1], 0));
        self::assertSame([], $catalog->load([], 7));
        self::assertSame([], $products->calls);
        self::assertSame([1, 5], array_keys($catalog->load([1, 2, 3, 4, 5], 7)));
        self::assertContains(['addWebsiteFilter', [[12]]], $products->calls);
        self::assertContains(['addStoreFilter', [7]], $products->calls);
        self::assertContains(['addAttributeToFilter', ['status', 1]], $products->calls);
        self::assertContains(['addAttributeToFilter', ['visibility', ['in' => [2, 4]]]], $products->calls);
    }

    public function testDisabledProductsAlsoInvalidateCachedArticlesWhenReactivated(): void
    {
        $article = new class extends View {
            public function __construct() {}
            public function getPost() { return new Post(['id' => 42]); }
            public function getRelatedPosts(): array { return []; }
        };
        (new ReflectionProperty(View::class, 'postProductLink'))->setValue($article, $this->links);
        self::assertContains('cat_p_7', $article->getIdentities());
    }

    public function testOnlyDedicatedParagraphCanInsertProductsAndOnlyOnce(): void
    {
        $article = new class extends View {
            public string $content = '<p>hello [blog-products]</p><p>[blog-products]</p><p>[blog-products]</p>';
            public function __construct() {}
            public function getPost() { return new Post(['content' => $this->content]); }
            public function escapeHtml($html, $allowed) { return $html; }
            public function getChildHtml($name) { return '<section>cards</section>'; }
            public function isLazyLoadImagesEnabled(): bool { return false; }
        };
        $normal = clone $article;
        $normal->content = '<p>Article</p>';
        self::assertSame('<p>hello [blog-products]</p><section>cards</section>', $article->getPreparedContentHtml());
        self::assertSame('', $article->getProductCardsHtml());
        self::assertSame('<p>Article</p>', $normal->getPreparedContentHtml());
        self::assertSame('<section>cards</section>', $normal->getProductCardsHtml());
    }

    public function testFinderMergesIdenticalNeedsAndExcludesUnavailableOrUnrelatedProducts(): void
    {
        $block = new class extends Products {
            public function __construct() {}
        };
        $items = [];
        foreach ([42 => true, 17 => false, 8 => true] as $id => $saleable) {
            $items[] = ['id' => $id, 'product' => new Product(['saleable' => $saleable])];
        }
        $rules = [
            ['label' => 'Unavailable', 'products' => [17, 99]],
            ['label' => 'Compact', 'products' => [42]],
            ['label' => 'Compact', 'products' => [42, 8]],
            ['label' => 'Oak', 'products' => [8]],
        ];
        self::assertSame([], $block->getFinder([$items[0]], $rules)['labels']);
        self::assertSame([], $block->getFinder($items, [])['labels']);
        self::assertSame([], $block->getFinder($items, [$rules[0]])['labels']);
        self::assertSame([
            'labels' => ['Compact', 'Oak'],
            'tokens' => [42 => [0], 8 => [0, 1]],
        ], $block->getFinder($items, $rules));
    }

    public function testOnlySaleableSimpleProductsHaveFormKeysAndPreviewsHaveNoTracking(): void
    {
        $block = new class extends Products {
            public bool $preview = false;
            public bool $extras = false;
            public function getUrl($path) { return 'https://shop.example/' . $path; }
            public function __construct() {}
            public function getGuide(array $items, bool $preview): array
            {
                return [
                    'rows' => [['label' => 'Width', 'cells' => [1 => '40 cm', 2 => '<untrusted>']]],
                    'matches' => [1 => ['Narrow room · Width 40 cm']],
                    'criteria' => [
                        ['label' => 'Compact <script>', 'products' => [1, 3]],
                        ['label' => 'Oak', 'products' => [1, 2]],
                    ],
                    'offers' => $this->extras ? [5 => [
                        'source' => 1, 'role' => 'extras',
                        'product' => new Product(['id' => 5, 'type_id' => 'simple', 'saleable' => true,
                            'name' => 'Cushion', 'sku' => 'C01', 'product_url' => '/cushion'])
                    ]] : [],
                    'selection' => $this->extras && !$preview
                ];
            }
            public function getParentBlock() { return $this; }
            public function isPreviewMode() { return $this->preview; }
            public function getPost() { return new Post(['id' => 42]); }
            public function getImage(...$args) { return $this; }
            public function getImageUrl() { return 'https://shop.example/test.jpg'; }
            public function getWidth() { return 100; }
            public function getHeight() { return 100; }
            public function escapeUrl($value) { return $this->escapeHtml($value); }
            public function escapeHtmlAttr($value) { return $this->escapeHtml($value); }
            public function escapeHtml($value) { return htmlspecialchars($value, ENT_QUOTES); }
            public function getCardPrice(Product $product, bool $comparison = false): string { return '<span>$4</span>'; }
            public function getBlockHtml($name) { return '<input name="form_key" value="sample"/>'; }
            public function getAddToCartUrl(...$args) { return 'https://shop.example/cart/add'; }
            public function getRelatedProducts()
            {
                $items = [];
                foreach ([
                    ['simple', true, false], ['configurable', true, true],
                    ['simple', false, false], ['simple', true, true],
                ] as $i => [$type, $stock, $options]) {
                    $items[] = [
                        'id' => $i + 1, 'sku' => '001"23', 'name' => '<script>demo</script>',
                        'url' => 'https://shop.example/item',
                        'product' => new Product(['type_id' => $type, 'name' => 'Chair', 'sku' => 'OAK',
                            'saleable' => $stock, 'has_options' => $options]),
                    ];
                }
                return $items;
            }
        };
        $render = static function () use ($block) {
            ob_start();
            include __DIR__ . '/../../app/code/ThirdParty/BlogArticle/view/frontend/templates/post/products.phtml';
            return ob_get_clean();
        };
        $html = $render();
        self::assertSame(1, substr_count($html, '<form '));
        self::assertSame(4, substr_count($html, 'data-blog-product-id'));
        self::assertStringContainsString('name="form_key"', $html);
        self::assertStringContainsString('name="blog_post_id" value="42" disabled', $html);
        self::assertStringContainsString('data-blog-sku="001&quot;23"', $html);
        self::assertStringContainsString('Choose options', $html);
        self::assertStringContainsString('Unavailable', $html);
        self::assertStringContainsString('Available to order', $html);
        self::assertStringNotContainsString('In stock', $html);
        self::assertStringContainsString('Compare products', $html);
        self::assertStringContainsString('Narrow room · Width 40 cm', $html);
        self::assertStringContainsString('class="blog-guide-finder" hidden', $html);
        self::assertStringContainsString('Compact &lt;script&gt;', $html);
        self::assertStringContainsString('data-guide-fits="0 1"', $html);
        self::assertStringContainsString('data-guide-fits="1"', $html);
        self::assertSame(2, substr_count($html, 'data-guide-fits=""'));
        self::assertStringContainsString('&lt;untrusted&gt;', $html);
        self::assertStringContainsString('Unknown', $html);
        self::assertStringContainsString('Show differences only', $html);
        self::assertSame(2, substr_count($html, 'data-compare-picker'));
        self::assertStringNotContainsString('<script>', $html);
        $block->extras = true;
        $html = $render();
        self::assertStringContainsString('Compatible accessories', $html);
        self::assertStringContainsString('Cushion', $html);
        self::assertStringContainsString('/blog/shopping/add', $html);
        self::assertStringContainsString('data-role="extras"', $html);
        self::assertStringNotContainsString('checked', $html);
        $block->preview = true;
        $html = $render();
        self::assertStringNotContainsString('data-blog-', $html);
        self::assertStringNotContainsString('<form ', $html);
    }
}
