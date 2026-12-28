<?php
declare(strict_types=1);

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;
use Magento\Framework\HTTP\Client\CurlFactory;
use ThirdParty\BlogArticle\Block\Adminhtml\Analytics;
use ThirdParty\BlogArticle\Block\Adminhtml\Health;
use ThirdParty\BlogArticle\Model\Editorial\Assistant;
use ThirdParty\BlogArticle\Model\Editorial\Settings;

if (getenv('BLOG_INTEGRATION_FIXTURE') !== 'yes') {
    throw new RuntimeException('Use the disposable Magento test service.');
}
require getcwd() . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('adminhtml');
$om->configure($om->get(\Magento\Framework\ObjectManager\ConfigLoaderInterface::class)->load('adminhtml'));
$check = static function ($ok, $message) {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$menu = $om->get(\Magento\Backend\Model\Menu\Config::class)->getMenu();
$acl = $om->get(\Magento\Framework\Acl\Builder::class)->getAcl();
foreach (['posts', 'health', 'analytics', 'assistant', 'mcp'] as $id) {
    $resource = 'ThirdParty_BlogArticle::' . $id;
    $check($acl->hasResource($resource), 'Missing ACL ' . $id);
    if (!in_array($id, ['assistant', 'mcp'], true)) {
        $check($menu->get($resource), 'Missing menu ' . $id);
    }
}
$check(!$om->get(Settings::class)->enabled(), 'Assistant must be off on a new store');
$layout = $om->get(\Magento\Framework\View\LayoutInterface::class);
$stats = $layout->createBlock(Analytics::class);
$check(!$stats->isTrackingEnabled(), 'Tracking must be off on a new store');
$check($stats->getReportRows() !== null, 'Analytics report query failed');
$check(str_contains($stats->setTemplate('ThirdParty_BlogArticle::analytics/report.phtml')->toHtml(), 'blog-analytics-store'), 'Analytics template');
$health = $layout->createBlock(Health::class);
$check(str_contains($health->setTemplate('ThirdParty_BlogArticle::health.phtml')->toHtml(), 'blog-audit'), 'Health template');
$check($om->get(\Magento\Config\Model\Config\Structure::class)
    ->getElement('blogarticle/assistant/api_key')->getType() === 'obscure', 'API key configuration');
$typePool = $om->get(\Magento\Config\Model\Config\TypePool::class);
$check($typePool->isPresent('blogarticle/assistant/api_key', 'sensitive'), 'Sensitive API key config export');
$check($typePool->isPresent('blogarticle/mcp/server_token', 'sensitive'), 'Sensitive MCP server token config export');
$check($typePool->isPresent('blogarticle/mcp/external_servers', 'sensitive'), 'Sensitive MCP external servers config export');
$mcpSettings = $om->get(\ThirdParty\BlogArticle\Model\Mcp\Settings::class);
$check(!$mcpSettings->isServerEnabled(), 'Inbound MCP HTTP server must be off by default');
$check(!$mcpSettings->isClientEnabled(), 'Outbound MCP client must be off by default');
$mcpServer = $om->get(\ThirdParty\BlogArticle\Model\Mcp\Server::class);
$mcpInit = json_decode((string) $mcpServer->handleJson('{"jsonrpc":"2.0","id":1,"method":"initialize","params":{}}'), true, 64, JSON_THROW_ON_ERROR);
$check(($mcpInit['result']['serverInfo']['name'] ?? '') === 'forma-editorial-studio-magento', 'MCP initialize serverInfo');
$studioStateRepo = $om->get(\ThirdParty\BlogArticle\Model\Editorial\Studio\StateRepository::class);
$studioStateRepo->save(999999, ['brief' => ['overview' => 'Smoke'], 'design_preset' => 'warm-linen']);
$loadedStudio = $studioStateRepo->load(999999);
$check(($loadedStudio['design_preset'] ?? '') === 'warm-linen', 'Studio state DB persistence');
$check($studioStateRepo->getDesignPreset(999999) === 'warm-linen', 'Studio design preset lookup');
$studioStateRepo->delete(999999);
$settings = new class extends Settings {
    public function __construct() {}
    public function enabled(?int $websiteId = null): bool { return true; }
    public function model(?int $websiteId = null): string { return 'test-model'; }
    public function key(?int $websiteId = null): string { return 'test-only'; }
};
$factory = new class extends CurlFactory {
    public function __construct() {}
    public function create(array $data = []) {
        return new class {
            public function setTimeout($value) {}
            public function setOption($key, $value) {}
            public function addHeader($name, $value) {}
            public function post($url, $payload) {
                $body = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
                if ($url !== 'https://api.openai.com/v1/responses' || $body['store'] !== false
                    || str_contains($body['input'], 'test-only') || str_contains($body['input'], 'do not send')) {
                    throw new RuntimeException('Unexpected provider request.');
                }
            }
            public function getStatus() { return 200; }
            public function getBody() {
                return '{"status":"completed","output":[{"type":"message","content":[{"type":"output_text","text":"Review this draft."}]}]}';
            }
        };
    }
};
// Explicitly provide the fake transport. Never require or contact an external AI account.
$service = new Assistant(
    $settings, $om->get(\ThirdParty\BlogArticle\Model\Editorial\Brief::class), $factory,
    $om->get(\ThirdParty\BlogArticle\Model\PostProductLink::class),
    $om->get(\ThirdParty\BlogArticle\Model\Health\CatalogSnapshot::class),
    $om->get(\Magento\Store\Model\StoreManagerInterface::class),
    $om->get(\ThirdParty\BlogArticle\Model\ResourceModel\Post\CollectionFactory::class),
    $om->get(\ThirdParty\BlogArticle\Model\PostFilter::class),
    $om->get(\ThirdParty\BlogArticle\Model\Config::class)
);
$form = ['mode' => 'summary', 'confirm' => '1', 'language' => 'English', 'store_id' => '1',
    'source' => '<p>This is a test.</p><script>do not send</script>', 'private' => 'do not send'];
$check($service->suggest($form) === 'Review this draft.', 'Assistant response');
echo "Admin ACL, menu, configuration, reports and offline editorial request passed.\n";
