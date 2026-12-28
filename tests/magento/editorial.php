<?php
declare(strict_types=1);

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Framework\View\LayoutInterface;
use ThirdParty\BlogArticle\Block\Adminhtml\Analytics;
use ThirdParty\BlogArticle\Block\Adminhtml\Insights;
use ThirdParty\BlogArticle\Model\Analytics\Trends;
use ThirdParty\BlogArticle\Model\Editorial\Studio\PatternLibrary;
use ThirdParty\BlogArticle\Model\Editorial\Studio\PatternDrafts;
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
    $layout = $om->get(LayoutInterface::class);
    $studio = $layout->createBlock(\ThirdParty\BlogArticle\Block\Adminhtml\Studio::class, 'qa.studio');
    $studio->setChild('patterns', $layout->createBlock(\Magento\Backend\Block\Template::class, 'qa.patterns')
        ->setTemplate('ThirdParty_BlogArticle::studio/library.phtml'));
    $check(str_contains($studio->getChildHtml('patterns'), 'data-lib="sync"'), 'Library template');
    $parent = $layout->createBlock(Analytics::class, 'qa.analytics');
    $child = $layout->createBlock(Insights::class, 'qa.insights');
    $parent->setChild('insights', $child);
    $child->setChild('console', $layout->createBlock(\Magento\Backend\Block\Template::class, 'qa.console')
        ->setTemplate('ThirdParty_BlogArticle::analytics/console.phtml'));
    $html = $child->setTemplate('ThirdParty_BlogArticle::analytics/insights.phtml')->toHtml();
    $check(str_contains($html, 'Blog Test Guide') && str_contains($html, 'js/search-console'), 'Report rendering');
} finally {
    $db->rollBack();
}
echo "Pattern ownership, linked approvals, ACL, trend deltas and Search Console UI passed.\n";
