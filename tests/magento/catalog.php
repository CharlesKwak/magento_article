<?php
declare(strict_types=1);

// Leaves an article and catalog fixtures for the subsequent HTTP storefront checks.
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Framework\App\Area;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Api\Data\PostInterface;
use ThirdParty\BlogArticle\Api\PostRepositoryInterface;
use ThirdParty\BlogArticle\Model\Catalog\StorefrontProducts;
use ThirdParty\BlogArticle\Model\Health\Report;
use ThirdParty\BlogArticle\Model\PostProductLink;

if (PHP_SAPI !== 'cli' || getenv('BLOG_INTEGRATION_FIXTURE') !== 'yes') {
    throw new RuntimeException('Run only inside the disposable Magento fixture.');
}
require getcwd() . '/app/bootstrap.php';

$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode(Area::AREA_ADMINHTML);
$stores = $om->get(StoreManagerInterface::class);
$store = $stores->getDefaultStoreView();
$storeId = (int) $store->getId();
$websiteId = (int) $store->getWebsiteId();
$check($storeId > 0 && $websiteId > 0, 'Missing default store or website.');
$stores->setCurrentStore(0);

$catalog = $om->get(ProductRepositoryInterface::class);
$fixtures = [
    'BLOG-QA-SIMPLE' => ['Blog QA Simple', Status::STATUS_ENABLED],
    'BLOG-QA-DISABLED' => ['Blog QA Disabled', Status::STATUS_DISABLED],
];
$ids = [];
foreach ($fixtures as $sku => [$name, $status]) {
    try {
        $product = $catalog->get($sku, true, 0, true);
        $check($product->getName() === $name, 'Fixture SKU belongs to another product.');
    } catch (NoSuchEntityException $missing) {
        $product = $om->create(Product::class);
        $product->setAttributeSetId($product->getDefaultAttributeSetId())
            ->setTypeId(Type::TYPE_SIMPLE)
            ->setSku($sku)
            ->setUrlKey(strtolower($sku));
    }
    $product->setStoreId(0)
        ->setName($name)
        ->setWebsiteIds([$websiteId])
        ->setVisibility(Visibility::VISIBILITY_BOTH)
        ->setStatus($status)
        ->setPrice(19.95)
        ->setTaxClassId(0)
        ->setWeight(1)
        ->setStockData(['manage_stock' => 1, 'use_config_manage_stock' => 0, 'qty' => 50, 'is_in_stock' => 1]);
    $ids[$sku] = (int) $catalog->save($product)->getId();
}
$indexers = $om->get(IndexerRegistry::class);
foreach (['cataloginventory_stock', 'catalog_product_price'] as $index) {
    $indexers->get($index)->reindexList(array_values($ids));
}
$stores->setCurrentStore($storeId);

$links = $om->get(PostProductLink::class);
$active = $ids['BLOG-QA-SIMPLE'];
$disabled = $ids['BLOG-QA-DISABLED'];
$references = $links->resolveProductIds('sku:BLOG-QA-SIMPLE,id:' . $disabled);
$check($references === [$active, $disabled], 'Explicit SKU and ID selection failed.');

$posts = $om->get(PostRepositoryInterface::class);
try {
    $post = $posts->getByUrlKey('blog-test-guide', false);
    $check($post->getTitle() === 'Blog Test Guide', 'Fixture URL belongs to another article.');
} catch (NoSuchEntityException $missing) {
    $post = $om->create(PostInterface::class);
}
$post->setUrlKey('blog-test-guide')
    ->setTitle('Blog Test Guide')
    ->setContent('<p>Test the current catalog.</p>'
        . '<figure><img src="/media/wysiwyg/blog-qa.jpg" alt="Guide fixture" onerror="unwanted()"></figure>'
        . '<p>[blog-products]</p><p>End of guide.</p>')
    ->setStoreId($storeId)
    ->setIsActive(1)
    ->setProductIds($references);
$saved = $posts->save($post);
$postId = (int) $saved->getPostId();
$check($postId > 0 && $saved->getUrlKey() === 'blog-test-guide', 'Article save failed.');
$check(in_array($postId, $links->getPostIdsForProduct($active), true), 'Product-to-post link missing.');
try {
    $links->setProductsFromInput($postId, 'sku:BLOG-QA-SIMPLE,sku:BLOG-QA-NO-SUCH-SKU');
    throw new RuntimeException('Missing SKU was accepted.');
} catch (LocalizedException $expected) {
    $actual = $links->getProductIdsForPost($postId);
    sort($actual);
    sort($references);
    $check($actual === $references, 'Invalid input changed product links.');
}

$cards = $om->get(StorefrontProducts::class);
$check($cards->load($references, 0) === [], 'Admin scope returned storefront products.');
$visible = $cards->load($references, $storeId);
$check(array_keys($visible) === [$active], 'Disabled item visible or active product missing.');
$check((bool) $visible[$active]->isSaleable(), 'Simple product is unavailable.');
$check(abs((float) $visible[$active]->getFinalPrice() - 19.95) < 0.005, 'Unexpected catalog price.');

$report = $om->get(Report::class);
foreach (array_keys($fixtures) as $sku) {
    $page = $report->page($storeId, 1, 180, $sku);
    $rows = array_column($page['rows'], null, 'id');
    $row = $rows[$postId] ?? null;
    $check($row !== null && $page['flagged'] > 0, 'SKU filter missed the affected article.');
    $check(($row['products'][$disabled]['problem'] ?? '') === 'disabled', 'Disabled product was not flagged.');
    $check(isset($row['products'][$active]) && $row['products'][$active]['problem'] === null, 'Active product flagged.');
    $check(str_contains(implode(' ', $row['issues']), 'BLOG-QA-DISABLED'), 'Health warning lost the affected SKU.');
}
printf("Catalog and health checks passed. Store %d, post %d, active %d, disabled %d\n", $storeId, $postId, $active, $disabled);
