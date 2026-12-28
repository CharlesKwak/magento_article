<?php
declare(strict_types=1);

use Magento\Framework\App\Area;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\MutableScopeConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Mail\Template\TransportBuilderFactory;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Framework\Translate\Inline\StateInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\Digest\{Mailer, Policy, Subscriptions, Topics};

if (PHP_SAPI !== 'cli' || getenv('BLOG_INTEGRATION_FIXTURE') !== 'yes') {
    throw new RuntimeException('Use the disposable Magento integration environment.');
}
require getcwd() . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode(Area::AREA_FRONTEND);
$om->configure($om->get(ConfigLoaderInterface::class)->load(Area::AREA_FRONTEND));
$stores = $om->get(StoreManagerInterface::class);
$store = (int) $stores->getDefaultStoreView()->getId();
$stores->setCurrentStore($store);
$config = $om->create(MutableScopeConfig::class);
$resource = $om->get(ResourceConnection::class);
$db = $resource->getConnection();
$table = $resource->getTableName(Subscriptions::TABLE);
$categories = $resource->getTableName('thirdparty_blogarticle_category');
$posts = $resource->getTableName('thirdparty_blogarticle_post');
$links = $resource->getTableName('thirdparty_blogarticle_post_product');
$check = static function (bool $ok, string $detail): void {
    if (!$ok) {
        throw new RuntimeException('Digest verification failed. ' . $detail);
    }
};

// Never instantiate a real mail transport. Capture the exact scoped template variables in memory.
$fake = new class extends TransportBuilderFactory {
    public array $messages = [];
    public function __construct() {}
    public function create(array $data = [])
    {
        return new class($this) {
            private array $data = [];
            public function __construct(private $factory) {}
            public function setTemplateIdentifier($id) { $this->data['template'] = $id; return $this; }
            public function setTemplateOptions($options) { $this->data['store'] = $options['store']; return $this; }
            public function setTemplateVars($vars) { $this->data['vars'] = $vars; return $this; }
            public function setFromByScope($sender, $storeId) { return $this; }
            public function addTo($email) { $this->data['to'] = $email; return $this; }
            public function getTransport() { return $this; }
            public function sendMessage() { $this->factory->messages[] = $this->data; }
        };
    }
};
$topics = $om->create(Topics::class, ['scope' => $config]);
$mail = new Mailer($stores, $fake, $om->get(StateInterface::class));
$service = new Subscriptions($resource, $om->get(EncryptorInterface::class), $topics, $mail, $om->get(\Psr\Log\LoggerInterface::class));
$token = static function (string $url): string {
    parse_str((string) parse_url($url, PHP_URL_QUERY), $params);
    return $params['token'] ?? '';
};
$db->beginTransaction();
try {
    $check(!$topics->enabled($store) && !$topics->enabled(0), 'Opt-in defaults.');
    $config->setValue('blogarticle/digest/enabled', 1, ScopeInterface::SCOPE_STORE, $store);
    $db->insert($categories, ['name' => 'Digest fixture', 'is_active' => 1]);
    $category = (int) $db->lastInsertId($categories);
    $end = Policy::weekBoundary(time());
    $insert = static function (string $title, array $changes = []) use ($db, $posts, $store, $category, $end): int {
        $db->insert($posts, $changes + [
            'title' => $title, 'content' => 'Article', 'url_key' => 'digest-' . bin2hex(random_bytes(6)),
            'category_id' => $category, 'store_id' => $store, 'is_active' => 1,
            'published_at' => gmdate('Y-m-d H:i:s', $end - 3600),
        ]);
        return (int) $db->lastInsertId($posts);
    };
    $insert('Unpublished', ['is_active' => 0]);
    $insert('Future', ['published_at' => gmdate('Y-m-d H:i:s', time() + 3600)]);
    $insert('Other store', ['store_id' => $store + 100]);
    $insert('Restricted', ['meta_robots' => 'NOINDEX,FOLLOW']);
    $insert('Earlier', ['published_at' => gmdate('Y-m-d H:i:s', $end - Policy::WEEK_SECONDS - 1)]);
    $insert('Other topic', ['category_id' => null]);
    $disabled = $insert('Unavailable item');
    $productId = (int) $db->fetchOne($db->select()->from($resource->getTableName('catalog_product_entity'), 'entity_id')
        ->where('sku = ?', 'BLOG-QA-DISABLED'));
    $check($productId > 0, 'Run catalog.php first.');
    $db->insert($links, ['post_id' => $disabled, 'product_id' => $productId]);
    $insert('Weekly guide', ['store_id' => null]);
    $hide = $insert('Removed before dispatch');

    $email = 'fixture@example.invalid';
    $ip = '192.0.2.1';
    $service->request($store, $category, $email, false, $ip);
    $check(!$fake->messages, 'Missing consent.');
    $service->request($store, $category, $email, true, $ip);
    $service->request($store, $category, strtoupper($email), true, $ip);
    $service->dispatch($store);
    $check(count($fake->messages) === 1, 'Duplicate or unconfirmed delivery.');
    $first = $fake->messages[0];
    $check($first['store'] === $store && $first['template'] === 'blogarticle_digest_confirm', 'Scoped confirmation.');
    $confirm = $token($first['vars']['confirm_url']);
    $remove = $token($first['vars']['remove_url']);
    $render = static function (array $message) use ($om, $store): string {
        $template = $om->create(\Magento\Email\Model\Template::class);
        $template->setDesignConfig(['area' => Area::AREA_FRONTEND, 'store' => $store])
            ->loadDefault($message['template']);
        return html_entity_decode($template->getProcessedTemplate($message['vars']));
    };
    $html = $render($first);
    $check(str_contains($html, $confirm) && str_contains($html, $remove) && str_contains($html, 'Digest fixture'),
        'Confirmation template.');
    $request = $om->get(\Magento\Framework\App\Request\Http::class);
    $request->setParam('choice', 'confirm')->setParam('token', $confirm);
    $landing = $om->get(\ThirdParty\BlogArticle\Controller\Digest\Manage::class)->execute();
    $response = $om->create(\Magento\Framework\App\Response\Http::class);
    $landing->renderResult($response);
    $html = $response->getBody();
    $check(str_contains($html, 'name="form_key"') && str_contains($html, $confirm)
        && str_contains($html, 'method="post"'), 'Scanner-safe confirmation page.');
    $check(!$service->change($store + 1, 'confirm', $confirm), 'Store token mismatch.');
    $check(!$service->change($store, 'unsubscribe', $confirm), 'Wrong-purpose token.');
    $check($service->change($store, 'confirm', $confirm), 'Confirmation.');
    $check(!$service->change($store, 'confirm', $confirm), 'Confirmation replay.');
    $where = ['remove_hash = ?' => hash('sha256', $remove)];
    $db->update($table, ['confirmed_at' => $end - 86400], $where);
    $db->update($posts, ['is_active' => 0], ['post_id = ?' => $hide]);
    $service->dispatch($store);
    $service->dispatch($store);
    $check(count($fake->messages) === 2, 'Weekly deduplication.');
    $digest = $fake->messages[1];
    $html = $render($digest);
    $check(str_contains($html, 'Weekly guide') && str_contains($html, $remove)
        && !str_contains($html, 'Unavailable item'), 'Weekly template.');
    $check($digest['to'] === $email && $digest['template'] === 'blogarticle_digest_weekly'
        && $digest['vars']['title0'] === 'Weekly guide' && !isset($digest['vars']['title1'])
        && $token($digest['vars']['remove_url']) === $remove, 'Visibility, catalog, topic or delivery mismatch.');

    $config->setValue('blogarticle/digest/enabled', 0, ScopeInterface::SCOPE_STORE, $store);
    $check($service->change($store, 'unsubscribe', $remove), 'Unsubscribe when disabled.');
    $check(!$service->change($store, 'unsubscribe', $remove), 'Unsubscribe replay.');
    $config->setValue('blogarticle/digest/enabled', 1, ScopeInterface::SCOPE_STORE, $store);
    $service->request($store, $category, $email, true, $ip);
    $new = $token($fake->messages[2]['vars']['confirm_url']);
    $db->update($table, ['requested_at' => time() - Policy::CONFIRM_SECONDS], ['confirm_hash = ?' => hash('sha256', $new)]);
    $check(!$service->change($store, 'confirm', $new), 'Expired confirmation accepted.');
    $service->prune();
    $service->request($store, $category, $email, true, $ip);
    $check(count($fake->messages) === 3, 'Address rate limit.');
} finally {
    $db->rollBack();
}
echo "Digest consent, fake mail, weekly eligibility, throttling and unsubscribe passed.\n";
