<?php
declare(strict_types=1);

use Magento\Checkout\Model\Session;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\MutableScopeConfig;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Framework\Stdlib\CookieManagerInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\Analytics\Consent;
use ThirdParty\BlogArticle\Model\Analytics\SearchActivity;

if (PHP_SAPI !== 'cli' || getenv('BLOG_INTEGRATION_FIXTURE') !== 'yes') {
    throw new RuntimeException('Use the disposable integration fixture.');
}
require getcwd() . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('frontend');
$om->configure($om->get(ConfigLoaderInterface::class)->load('frontend'));
$stores = $om->get(StoreManagerInterface::class);
$store = $stores->getDefaultStoreView();
$storeId = (int) $store->getId();
$stores->setCurrentStore($storeId);
$check = static function ($ok, string $why) {
    if (!$ok) {
        throw new RuntimeException($why);
    }
};
$config = $om->create(MutableScopeConfig::class);
$config->setValue('blogarticle/analytics/enabled', 1, ScopeInterface::SCOPE_STORE);
$config->setValue(SearchActivity::ENABLED, 1, ScopeInterface::SCOPE_STORE);
$request = $om->get(Http::class);
$session = $om->get(Session::class);
$resource = $om->get(ResourceConnection::class);
$db = $resource->getConnection();
$consent = new Consent($config, $stores, $om->get(CookieManagerInterface::class), $request);
$service = new SearchActivity($resource, $consent, $session, $stores, $config);
$db->beginTransaction();
try {
    $table = $resource->getTableName('search_query');
    $db->insert($table, ['query_text' => 'Test Guide search', 'store_id' => $storeId, 'num_results' => 0]);
    $id = (int) $db->lastInsertId($table);
    $daily = $resource->getTableName(SearchActivity::TABLE);
    $db->delete($daily);
    $service->observe($id, 'view');
    $check(!$db->fetchOne($db->select()->from($daily, 'COUNT(*)')), 'Missing consent was accepted');
    $_COOKIE['user_allowed_save_cookie'] = json_encode([(int) $store->getWebsiteId() => 1]);
    for ($i = 0; $i < 5; $i++) {
        $session->unsetData('blog_article_search_window');
        $service->observe($id, 'view');
        $service->observe($id, 'view');
        if ($i === 0) {
            $service->observe($id, 'guide');
            $service->observe($id, 'product');
        }
        if ($i < 4) {
            $check(!$service->gaps($storeId, 7), 'Rare search displayed');
        }
    }
    $gap = $service->gaps($storeId, 7)[0];
    $check((int) $gap['ignored'] === 4 && (int) $gap['guides'] === 1 && (int) $gap['empty_views'] === 5,
        'Search activity deduplication or aggregation');
    $check(!$service->gaps($storeId + 1, 7), 'Search scope');
    $db->update($daily, ['event_day' => '2020-01-01']);
    $service->purge();
    $check(!$db->fetchOne($db->select()->from($daily, 'COUNT(*)')), 'Retention');
} finally {
    $db->rollBack();
}
echo "Consent, search reporting threshold, store isolation and retention passed.\n";
