<?php
declare(strict_types=1);

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Link as LinkType;
use Magento\Catalog\Model\ResourceModel\Product\Link;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as Products;
use Magento\Checkout\Model\Cart;
use Magento\Framework\App\Area;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\MutableScopeConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\Catalog\{GuideCart, GuideComparison, GuideOffers, StorefrontProducts};
use ThirdParty\BlogArticle\Model\PostFactory;

if (PHP_SAPI !== 'cli' || getenv('BLOG_INTEGRATION_FIXTURE') !== 'yes') {
    throw new RuntimeException('Run only inside the disposable test store.');
}
require getcwd() . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode(Area::AREA_FRONTEND);
$om->configure($om->get(ConfigLoaderInterface::class)->load(Area::AREA_FRONTEND));
$stores = $om->get(StoreManagerInterface::class);
$store = $stores->getDefaultStoreView();
$storeId = (int) $store->getId();
$stores->setCurrentStore(0);
$check = static function ($condition, $message): void {
    if (!$condition) {
        throw new RuntimeException('Shopping check failed: ' . $message);
    }
};
$repo = $om->get(ProductRepositoryInterface::class);
try {
    $extra = $repo->get('BLOG-QA-ACCESSORY', true, 0, true);
    $check($extra->getName() === 'Blog QA Accessory', 'unexpected SKU owner');
} catch (NoSuchEntityException $e) {
    $extra = $om->create(Product::class);
    $extra->setAttributeSetId($extra->getDefaultAttributeSetId())->setSku('BLOG-QA-ACCESSORY')
        ->setTypeId('simple')->setVisibility(4)->setStatus(1)->setUrlKey('blog-qa-accessory')
        ->setName('Blog QA Accessory')->setStoreId(0)->setWebsiteIds([(int) $store->getWebsiteId()])
        ->setPrice(12)->setWeight(1)->setTaxClassId(0)
        ->setStockData(['manage_stock' => 1, 'use_config_manage_stock' => 0, 'qty' => 50, 'is_in_stock' => 1]);
    $extra = $repo->save($extra);
}
$target = (int) $extra->getId();
foreach (['cataloginventory_stock', 'catalog_product_price'] as $index) {
    $om->get(IndexerRegistry::class)->get($index)->reindexList([$target]);
}
$stores->setCurrentStore($storeId);
$source = (int) $repo->get('BLOG-QA-SIMPLE')->getId();
$hidden = (int) $repo->get('BLOG-QA-DISABLED')->getId();
$post = (int) $om->get(PostFactory::class)->create()->load('blog-test-guide', 'url_key')->getId();
$check(min($post, $source, $target, $hidden, $storeId) > 0, 'run catalog.php first');
$config = $om->create(MutableScopeConfig::class);
$settings = static function ($key, $value) use ($config, $storeId): void {
    $config->setValue('blogarticle/shopping/' . $key, $value, ScopeInterface::SCOPE_STORE, $storeId);
};
$settings('compare', 1);
$settings('selection', 1);
$settings('profiles', '[{"category":0,"attributes":{"name":"","cost":"","sku":""},"rules":['
    . '{"attribute":"sku","operator":"eq","value":"BLOG-QA-ACCESSORY","label":"Private SKU"},'
    . '{"attribute":"name","operator":"eq","value":"Blog QA Simple","label":"Test match"},'
    . '{"attribute":"name","operator":"eq","value":"Blog QA Missing","label":"No matching products"}]}]');
$resources = $om->get(ResourceConnection::class);
$db = $resources->getConnection();
$catalog = $om->get(StorefrontProducts::class);
$links = $om->get(Link::class);
$db->beginTransaction();
try {
    // Only the name is public. The SKU rule would match a real product if private fields leaked.
    $eav = $om->get(\Magento\Eav\Model\Config::class);
    foreach (['name' => 1, 'cost' => 0, 'sku' => 0] as $code => $public) {
        $db->update($resources->getTableName('catalog_eav_attribute'), [
            'is_visible_on_front' => $public, 'is_comparable' => 1,
        ], ['attribute_id = ?' => (int) $eav->getAttribute(Product::ENTITY, $code)->getId()]);
    }
    $comparison = new GuideComparison($config, $om->get(CollectionFactory::class), $om->get(Products::class));
    $details = $comparison->describe([$source, $target], $storeId);
    $check(count($details['rows']) === 1 && $details['rows'][0]['cells'][$target] === 'Blog QA Accessory',
        'public EAV attribute and hidden cost');
    $check(isset($details['matches'][$source]) && !isset($details['matches'][$target]), 'use case rule');
    $check($details['criteria'] === [1 => ['label' => 'Test match', 'products' => [$source]]],
        'finder must retain rule IDs and exclude private and unmatched rules');
    $check($comparison->describe([$target], $storeId)['criteria'] === [], 'finder leaked a previous selection');
    $settings('compare', 0);
    $check($comparison->describe([$source, $target], $storeId)['criteria'] === [], 'finder when comparison is off');
    $settings('compare', 1);
    foreach ([LinkType::LINK_TYPE_UPSELL, LinkType::LINK_TYPE_CROSSSELL] as $type) {
        $links->saveProductLinks($source, [$target => ['position' => 1], $hidden => ['position' => 2]], $type);
    }
    $offers = new GuideOffers($config, $catalog);
    $products = $catalog->load([$source], $storeId);
    $check(!$offers->resolve($products, $storeId)['offers'], 'implicit recommendation');
    $settings('extras', 1);
    $settings('substitutes', 1);
    $set = $offers->resolve($products, $storeId);
    $check(($set['offers'][$target]['role'] ?? '') === 'extras' && !isset($set['offers'][$hidden]), 'cross-sells');
    $products[$source]->setData('salable', false);
    $set = $offers->resolve($products, $storeId);
    $check(($set['offers'][$target]['role'] ?? '') === 'substitutes', 'up-sell fallback');

    $service = $om->create(GuideCart::class, ['offers' => $offers]);
    $check(!$service->add($post, $target, $target, 'primary'), 'foreign SKU');
    $check(!$service->add($post, $source, $target, 'substitutes'), 'stale substitute');
    $check(!$service->add($post, $source, $hidden, 'extras'), 'disabled accessory');
    $check($service->add($post, $source, $source, 'primary'), 'initial choice');
    $settings('extras', 0);
    $check(!$service->add($post, $source, $target, 'extras'), 'revoked accessory');
    $settings('extras', 1);
    $check($service->add($post, $source, $target, 'extras'), 'approved accessory');
    $cart = $om->get(Cart::class)->getQuote()->getAllVisibleItems();
    $check(count($cart) === 2, 'partial failures changed the cart');
} finally {
    $db->rollBack();
}
echo "Shopping comparison, finder criteria, use cases, offer revalidation and guest cart selections passed.\n";
