<?php
declare(strict_types=1);

use Magento\Backend\Block\Template\Context;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Framework\View\LayoutInterface;
use ThirdParty\BlogArticle\Block\Adminhtml\Analytics;
use ThirdParty\BlogArticle\Block\Adminhtml\Insights;
use ThirdParty\BlogArticle\Model\Analytics\ReviewPriorities;
use ThirdParty\BlogArticle\Model\Analytics\Trends;
use ThirdParty\BlogArticle\Model\Editorial\Studio\PatternLibrary;
use ThirdParty\BlogArticle\Model\Editorial\Studio\PatternDrafts;
use ThirdParty\BlogArticle\Model\Health\Report;
use ThirdParty\BlogArticle\Model\Revision\Workflow;
use ThirdParty\BlogArticle\Model\Editorial\Studio\StateRepository;
use ThirdParty\BlogArticle\Model\PostFactory;

if (PHP_SAPI !== 'cli' || getenv('BLOG_INTEGRATION_FIXTURE') !== 'yes') {
    throw new RuntimeException('Use the disposable integration fixture.');
}
require getcwd() . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('adminhtml');
$om->configure($om->get(ConfigLoaderInterface::class)->load('adminhtml'));
$check = static function ($ok, string $why) {
    if (!$ok) {
        throw new RuntimeException($why);
    }
};
$post = $om->get(PostFactory::class)->create()->load('blog-test-guide','url_key');
$id = (int) $post->getId();
$store = (int) $post->getStoreId();
$lib = $om->get(PatternLibrary::class);
$resource = $om->get(ResourceConnection::class);
$db = $resource->getConnection();
$acl = $om->get(\Magento\Framework\Acl\Builder::class)->getAcl();
foreach (['patterns','revisions','approve_revisions'] as $rule) {
    $check($acl->hasResource('ThirdParty_BlogArticle::' . $rule), 'Missing permission ' . $rule);
}
$db->beginTransaction();
try {
    $block = ['type' => 'rich_section','body' => 'Check stock','skus' => ['private']];
    $pattern = $lib->save($store, 'Fixture pattern', [$block]);
    $check(count($lib->all($store)) === 1 && $lib->all(0) === [], 'Pattern scope');
    $check(!isset($lib->all($store)[0]['blocks'][0]['skus']), 'Product references leaked');
    $block['id'] = "lib-{$pattern}-v1-sec-2";
    $om->get(StateRepository::class)->save($id, ['wireframe' => ['blocks' => [$block]]]);
    $check(($lib->usages($store, $pattern)[0]['id'] ?? 0) === $id, 'No linked usage');
    $lib->save($store, 'Revised pattern', [['type' => 'rich_section', 'body' => 'New']], $pattern, 1);
    try {
        $lib->save($store, 'Stale', [$block], $pattern, 1);
        throw new RuntimeException('Stale library update succeeded');
    } catch (LocalizedException $expected) {
        $check($lib->all($store)[0]['label'] === 'Revised pattern', 'Conflict lost');
    }
    $drafts = $om->get(PatternDrafts::class);
    $db->update($resource->getTableName('thirdparty_blogarticle_post'),
        ['content' => '<p>Check stock</p>'], ['post_id = ?' => $id]);
    $change = $drafts->prepare($store, $pattern, 2, $id);
    $check($change['after'][0]['body'] === 'New' && $change['before'][0]['body'] === 'Check stock', 'Linked proposal');
    $payload = ['hash' => $change['hash'], 'after' => '<p>New</p>'];
    try {
        $drafts->propose($store, $pattern, 2, $id, 31, $payload + ['before' => '<p>Stale</p>']);
        throw new RuntimeException('Mismatched Classic editor content accepted');
    } catch (LocalizedException $expected) {
        $check(str_contains($expected->getMessage(), 'wireframe'), 'Unexpected proposal failure');
    }
    $revision = $drafts->propose($store, $pattern, 2, $id, 31, $payload + ['before' => '<p>Check stock</p>']);
    $workflow = $om->get(Workflow::class);
    $check($workflow->current($id)['fields']['content'] === '<p>Check stock</p>', 'Premature pattern publication');
    $workflow->approve($id, $revision, 32);
    $check($workflow->current($id)['fields']['content'] === '<p>New</p>'
        && $lib->usages($store, $pattern)[0]['version'] === 2, 'Pattern approval did not update both copies');
    $table = $resource->getTableName('thirdparty_blogarticle_analytics');
    $db->delete($table, ['store_id = ?' => $store]);
    foreach ([1 => 3, 8 => 11] as $age => $clicks) {
        $db->insert($table, ['store_id' => $store, 'event_day' => gmdate('Y-m-d', time() - $age * 86400),
            'post_id' => $id, 'product_id' => 1, 'clicks' => $clicks,'impressions' => 14]);
    }
    $rows = $om->get(Trends::class)->articles($store, 7);
    $check($rows[0]['change'] === -8 && $rows[0]['review'] !== '', 'Comparison periods');

    // A global guide lost more clicks, but the store guide has a disabled product from catalog.php.
    $posts = $resource->getTableName('thirdparty_blogarticle_post');
    $db->insert($posts, ['title' => 'Global guide', 'content' => '[blog-products]', 'store_id' => null]);
    $global = (int) $db->lastInsertId($posts);
    $db->insert($table, [
        'store_id' => $store, 'event_day' => gmdate('Y-m-d', time() - 8 * 86400),
        'post_id' => $global, 'product_id' => 1, 'clicks' => 15, 'impressions' => 20,
    ]);
    $rows = $om->get(Trends::class)->articles($store, 7);
    $priorities = $om->get(ReviewPriorities::class);
    $queue = $priorities->forTrends($store, $rows);
    $check(array_column($queue, 'id') === [$id, $global], 'Availability should outrank a larger click decline');
    $check($queue[0]['title'] === 'Blog Test Guide' && $queue[0]['prior_clicks'] === 11
        && $queue[0]['clicks'] === 3 && $queue[0]['lost'] === 8, 'Click counts mapped to the wrong guide');
    $check($queue[0]['product_problems'] === 1 && str_contains(implode(' ', $queue[0]['issues']), 'BLOG-QA-DISABLED'),
        'Priority queue lost the disabled product');
    $check($queue[1]['lost'] === 15 && $queue[1]['product_problems'] === 0 && $queue[1]['issues'],
        'A global guide with an empty product slot should have an editorial warning');
    $check($priorities->forTrends(0, $rows) === [], 'Priority queue exposed data in Admin scope');

    // Reuse the measured trends while publication and store scope change underneath the report.
    foreach ([
        ['store_id' => $store + 1],
        ['store_id' => null, 'is_active' => 0],
        ['is_active' => 1, 'published_at' => gmdate('Y-m-d H:i:s', time() + 86400)],
    ] as $change) {
        $db->update($posts, $change, ['post_id = ?' => $global]);
        $check(array_column($priorities->forTrends($store, $rows), 'id') === [$id],
            'An unavailable guide survived the current store and publication checks');
    }
    $layout = $om->get(LayoutInterface::class);
    $studio = $layout->createBlock(\ThirdParty\BlogArticle\Block\Adminhtml\Studio::class, 'qa.studio');
    $studio->setChild('patterns', $layout->createBlock(\Magento\Backend\Block\Template::class, 'qa.patterns')
        ->setTemplate('ThirdParty_BlogArticle::studio/library.phtml'));
    $check(str_contains($studio->getChildHtml('patterns'), 'data-lib="sync"'), 'Library template');
    $authorization = new class implements AuthorizationInterface {
        public array $grants = [];

        public function isAllowed($resource, $privilege = null): bool
        {
            return in_array($resource, $this->grants, true);
        }
    };
    $checks = new class ($om->get(Report::class)) extends ReviewPriorities {
        public int $calls = 0;

        public function forTrends(int $store, array $trends): array
        {
            $this->calls++;
            return parent::forTrends($store, $trends);
        }
    };
    $context = $om->create(Context::class, ['authorization' => $authorization]);
    $parent = $layout->createBlock(Analytics::class, 'qa.analytics', ['context' => $context]);
    $parent->getRequest()->setParam('store_id', $store);
    $parent->getRequest()->setParam('days', 7);
    $child = $layout->createBlock(Insights::class, 'qa.insights', ['context' => $context, 'priorities' => $checks]);
    $parent->setChild('insights', $child);
    $child->setChild('console', $layout->createBlock(\Magento\Backend\Block\Template::class, 'qa.console')
        ->setTemplate('ThirdParty_BlogArticle::analytics/console.phtml'));
    $child->setTemplate('ThirdParty_BlogArticle::analytics/insights.phtml');
    $required = ['ThirdParty_BlogArticle::analytics', 'ThirdParty_BlogArticle::health', 'Magento_Catalog::products'];
    foreach ($required as $missing) {
        $authorization->grants = array_diff($required, [$missing]);
        $html = $child->toHtml();
        $check($checks->calls === 0 && !str_contains($html, 'blog-priority-title')
            && !str_contains($html, 'BLOG-QA-DISABLED'), 'Priority checks ran or leaked without ' . $missing);
    }
    $authorization->grants = $required;
    $html = $child->toHtml();
    $check($checks->calls === 1 && str_contains($html, 'id="blog-editorial-priorities"')
        && str_contains($html, 'BLOG-QA-DISABLED'), 'Granted role cannot review product warnings');
    $check($parent->editLink($id) === '', 'Review permissions also granted editing');
    $check(str_contains($html, 'Blog Test Guide') && str_contains($html, 'js/search-console'), 'Report rendering');
} finally {
    $db->rollBack();
}
echo "Pattern ownership, linked approvals, ACL, trend deltas, review priorities and Search Console UI passed.\n";
