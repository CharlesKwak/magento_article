<?php
declare(strict_types=1);

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Checkout\Model\Session;
use Magento\Framework\App\Area;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\MutableScopeConfig;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Framework\Stdlib\CookieManagerInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Item;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Controller\Analytics\Track;
use ThirdParty\BlogArticle\Model\Analytics\{Attribution, Consent, Counters};
use ThirdParty\BlogArticle\Model\Catalog\StorefrontProducts;
use ThirdParty\BlogArticle\Model\PostFactory;
use ThirdParty\BlogArticle\Model\PostProductLink;
use ThirdParty\BlogArticle\Observer\Analytics\{CartAdded, OrderSuccess};

if (PHP_SAPI !== 'cli' || getenv('BLOG_INTEGRATION_FIXTURE') !== 'yes') {
    throw new RuntimeException('Run only in the disposable blog integration environment.');
}

require getcwd() . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode(Area::AREA_FRONTEND);
$om->configure($om->get(ConfigLoaderInterface::class)->load(Area::AREA_FRONTEND));
$stores = $om->get(StoreManagerInterface::class);
$store = $stores->getDefaultStoreView();
$storeId = (int) $store->getId();
$stores->setCurrentStore($storeId);

$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException('Blog analytics integration failed. ' . $message);
    }
};
$post = $om->get(PostFactory::class)->create()->load('blog-test-guide', 'url_key');
$product = $om->get(ProductRepositoryInterface::class)->get('BLOG-QA-SIMPLE', false, $storeId);
$postId = (int) $post->getId();
$productId = (int) $product->getId();
$linked = $om->get(PostProductLink::class)->getProductIdsForPost($postId);
$check($storeId > 0 && $postId > 0 && in_array($productId, $linked, true), 'Run catalog.php first.');
$check(isset($om->get(StorefrontProducts::class)->load($linked, $storeId)[$productId]), 'Product is ineligible.');

$resource = $om->get(ResourceConnection::class);
$db = $resource->getConnection();
$table = $resource->getTableName('thirdparty_blogarticle_analytics');
$check($db->isTableExists($table), 'Missing aggregate table.');
$columns = array_change_key_case($db->describeTable($table), CASE_LOWER);
$check(array_keys($columns) === [
    'store_id', 'event_day', 'post_id', 'product_id', 'impressions', 'clicks', 'carts', 'orders',
], 'Unexpected aggregate columns.');

$counters = $om->get(Counters::class);
$report = static function (int $days = 7) use ($counters, $storeId, $postId, $productId, $post, $product, $check): array {
    foreach ($counters->report($storeId, $days) as $row) {
        if ((int) $row['post_id'] === $postId && (int) $row['product_id'] === $productId) {
            $check($row['title'] === $post->getTitle() && $row['sku'] === $product->getSku(), 'Title or SKU mismatch.');
            return [(int) $row['impressions'], (int) $row['clicks'], (int) $row['carts'], (int) $row['orders']];
        }
    }
    return [];
};

// Enable only this process. Leave the store's persisted settings and checkout records untouched.
$config = $om->create(MutableScopeConfig::class);
$config->setValue('blogarticle/analytics/enabled', 1, ScopeInterface::SCOPE_STORE);
$config->setValue('web/cookie/cookie_restriction', 1, ScopeInterface::SCOPE_STORE);
$request = $om->get(Http::class);
$consent = new Consent($config, $stores, $om->get(CookieManagerInterface::class), $request);
$session = $om->get(Session::class);
$session->unsetData('blog_article_touches');
$session->unsetData('blog_article_requests');
$service = new Attribution(
    $consent,
    $session,
    $stores,
    $om->get(\ThirdParty\BlogArticle\Model\PostVisibility::class),
    $om->get(PostFactory::class),
    $om->get(PostProductLink::class),
    $om->get(StorefrontProducts::class),
    $counters
);
$track = new Track($request, $om->get(RawFactory::class), $om->get(Validator::class), $service);
$request->setParam('post_id', $postId)->setParam('product_id', $productId)->setParam('event', 'click');
$initialQuoteId = $session->getQuoteId();
$accept = json_encode([(int) $store->getWebsiteId() => 1], JSON_THROW_ON_ERROR);
$db->beginTransaction();
try {
    $db->delete($table, ['store_id = ?' => $storeId, 'post_id = ?' => $postId, 'product_id = ?' => $productId]);
    unset($_COOKIE['user_allowed_save_cookie'], $_COOKIE['blog_analytics_consent']);
    $request->setParam('form_key', $om->get(FormKey::class)->getFormKey());
    $track->execute();
    $check(!$consent->allowed() && $report() === [], 'A guest without consent was tracked.');
    $_COOKIE['user_allowed_save_cookie'] = $accept;
    $check($consent->allowed(), 'Magento website consent was not recognized.');
    $request->setParam('form_key', 'invalid');
    $track->execute();
    $check($report() === [], 'Invalid form key was accepted.');
    $request->setParam('form_key', $om->get(FormKey::class)->getFormKey());
    foreach (['order', 'cart', 'impression', 'impression', 'click', 'click'] as $event) {
        $request->setParam('event', $event);
        $track->execute();
    }
    $check($report() === [1, 1, 0, 0], 'Browser event validation or deduplication failed.');

    // Pass real Magento event, order and line models to observers without creating a sale.
    $session->setQuoteId(555);
    $cart = new CartAdded($service);
    $cartEvent = new Observer(['event' => new Event(['request' => $request, 'product' => $product])]);
    $cart->execute($cartEvent);
    $cart->execute($cartEvent);
    $check($report() === [1, 1, 1, 0], 'Cart attribution failed.');
    $line = $om->create(Item::class)->setProductId($productId);
    $order = $om->create(Order::class)->setId(9001)->setStoreId($storeId)->setQuoteId(556)
        ->setState(Order::STATE_PROCESSING)->setItems([$line]);
    $success = new OrderSuccess($service);
    $orderEvent = new Observer(['event' => new Event(['order' => $order])]);
    $success->execute($orderEvent);
    $check($report() === [1, 1, 1, 0], 'Unrelated quote received credit.');
    $order->setQuoteId(555);
    $success->execute($orderEvent);
    $success->execute($orderEvent);
    $check($report() === [1, 1, 1, 1], 'Assisted order was missed or counted twice.');

    $_COOKIE['blog_analytics_consent'] = '{}';
    $track->execute();
    $check(!$consent->allowed() && !$session->getData('blog_article_touches'), 'Opt-out retained active attribution.');
    foreach ([10, 40] as $age) {
        $counters->increment($storeId, $postId, $productId, [
            'event_day' => gmdate('Y-m-d', time() - $age * 86400), 'impressions' => 1,
        ]);
    }
    $check($report() === [1, 1, 1, 1], 'Seven-day period leaked older activity.');
    $check($report(30) === [2, 1, 1, 1] && $report(90) === [3, 1, 1, 1], 'Report periods disagree.');
} finally {
    $db->rollBack();
    $session->setQuoteId($initialQuoteId);
    $session->unsetData('blog_article_touches');
    $session->unsetData('blog_article_requests');
}
echo "Blog analytics schema, consent, controller, checkout observers, deduplication and reports passed.\n";
