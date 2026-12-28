<?php
declare(strict_types=1);

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use ThirdParty\BlogArticle\Block\Adminhtml\Revision;
use ThirdParty\BlogArticle\Cron\PublishRevisions;
use ThirdParty\BlogArticle\Model\Editorial\Studio\StateRepository;
use ThirdParty\BlogArticle\Model\PostFactory;
use ThirdParty\BlogArticle\Model\PostWriter;
use ThirdParty\BlogArticle\Model\Revision\Workflow;

if (PHP_SAPI !== 'cli' || getenv('BLOG_INTEGRATION_FIXTURE') !== 'yes') {
    throw new RuntimeException('Use the disposable Magento test service.');
}
require getcwd() . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('adminhtml');
$om->configure($om->get(\Magento\Framework\ObjectManager\ConfigLoaderInterface::class)->load('adminhtml'));
$check = static function ($condition, $message) {
    if (!$condition) {
        throw new RuntimeException('Revisions: ' . $message);
    }
};
$expectConflict = static function (callable $action) {
    try {
        $action();
        throw new RuntimeException('Conflicting revision was accepted.');
    } catch (LocalizedException) {
        // Expected.
    }
};
$acl = $om->get(\Magento\Framework\Acl\Builder::class)->getAcl();
$check($acl->hasResource('ThirdParty_BlogArticle::revisions'), 'revision ACL');
$check($acl->hasResource('ThirdParty_BlogArticle::approve_revisions'), 'approval ACL');
$check($om->get(\Magento\Backend\Model\Menu\Config::class)->getMenu()
    ->get('ThirdParty_BlogArticle::revisions'), 'revisions menu');
$resource = $om->get(ResourceConnection::class);
$db = $resource->getConnection();
$workflow = $om->get(Workflow::class);
$factory = $om->get(PostFactory::class);
$fixture = $factory->create()->load('blog-test-guide', 'url_key');
$check($fixture->getId(), 'Run catalog.php first');
$original = $workflow->current((int) $fixture->getId());
$tagTable = $resource->getTableName('thirdparty_blogarticle_tag');
$tagKey = 'revision-fixture-' . bin2hex(random_bytes(5));
$db->insert($tagTable, ['name' => 'For revision tests', 'url_key' => $tagKey]);
$tag = (int) $db->lastInsertId($tagTable);
$copy = $factory->create()->setData([
    'title' => 'Editor test', 'url_key' => $tagKey, 'store_id' => (int) $fixture->getStoreId(),
    'content' => '<p>Before</p>', 'view_count' => 10, 'is_active' => 1
]);
try {
    $om->get(PostWriter::class)->save($copy, [$tag], $original['product_ids']);
    $postId = (int) $copy->getId();
    $comments = $resource->getTableName('thirdparty_blogarticle_comment');
    $db->insert($comments, ['post_id' => $postId, 'author_name' => 'Fixture', 'content' => 'Preserve me']);
    $live = $workflow->current($postId);
    $candidate = $workflow->draft($postId, $live['hash'], [
        'title' => 'Review <img src=x>', 'content' => '<p>After</p>', 'product_skus' => 'sku:BLOG-QA-SIMPLE',
        'tag_ids' => [], 'url_key' => 'forbidden', 'view_count' => 1,
        'studio_state_json' => '{"brief":{"goal":"New studio draft"}}'
    ], 17);
    $other = $workflow->draft($postId, $live['hash'], ['title' => 'Concurrent'], 18);
    $check($workflow->current($postId) === $live, 'draft changed the post');
    $request = $om->get(\Magento\Framework\App\RequestInterface::class);
    $request->setParam('post_id', $postId)->setParam('revision_id', $candidate);
    $layout = $om->get(\Magento\Framework\View\LayoutInterface::class);
    $review = $layout->createBlock(Revision::class)->setTemplate('ThirdParty_BlogArticle::revision/index.phtml')->toHtml();
    $check(str_contains($review, 'revision-diff') && !str_contains($review, '<img src=x>'), 'Admin comparison and escaping');
    $workflow->approve($postId, $candidate, 19);
    $after = $workflow->current($postId);
    $check($after['fields']['content'] === '<p>After</p>' && $after['scope'] === $live['scope'], 'live article identity');
    $check($after['tag_ids'] === [] && count($after['product_ids']) === 1, 'relationships not replaced');
    $check(($after['studio']['brief']['goal'] ?? '') === 'New studio draft', 'studio not saved');
    $check((int) $factory->create()->load($postId)->getViewCount() === 10, 'views overwritten');
    $check($db->fetchOne($db->select()->from($comments, ['content'])->where('post_id = ?', $postId)) === 'Preserve me', 'lost comment');
    $expectConflict(fn() => $workflow->approve($postId, $other, 19));
    $expectConflict(fn() => $workflow->approve($postId, $candidate, 19));
    $expectConflict(fn() => $workflow->draft($postId, $live['hash'], ['title' => 'Stale'], 17));

    $archived = $workflow->history($postId, 1)[0];
    $check($archived['status'] === 'archived', 'before state was not archived');
    $restore = $workflow->draft($postId, $after['hash'], ['source_revision' => $archived['revision_id']], 17);
    $when = gmdate('Y-m-d H:i:s', time() + 3600);
    $workflow->approve($postId, $restore, 19, $when);
    $check($workflow->publishDue() === 0 && $workflow->current($postId) === $after, 'published ahead of schedule');
    $table = $resource->getTableName(Workflow::TABLE);
    $due = static function ($id) use ($db, $table) {
        $db->update($table, ['publish_at' => gmdate('Y-m-d H:i:s', time() - 2)], ['revision_id = ?' => $id]);
    };
    $due($restore);
    $om->get(PublishRevisions::class)->execute();
    $check($workflow->current($postId) === $live, 'restore failed to recover fields, Studio, tags or products');
    $check($workflow->publishDue() === 0, 'scheduled revision applied twice');

    $stale = $workflow->draft($postId, $live['hash'], ['content' => '<p>Stale</p>'], 17);
    $workflow->approve($postId, $stale, 19, $when);
    $due($stale);
    $factory->create()->load($postId)->setTitle('Changed outside queue')->save();
    $check($workflow->publishDue() === 0 && $workflow->revision($postId, $stale)['status'] === 'conflict', 'scheduled conflict');
    $check($workflow->current($postId)['fields']['title'] === 'Changed outside queue', 'stale write');
    $workflow->cancel($postId, $other, 19);
    $check($workflow->revision($postId, $other)['status'] === 'cancelled', 'cancellation failed');
} finally {
    if ($copy->getId()) {
        $om->get(StateRepository::class)->delete((int) $copy->getId());
        foreach (['post_tag', 'post_product', 'comment', 'revision', 'post'] as $table) {
            $db->delete($resource->getTableName('thirdparty_blogarticle_' . $table), ['post_id = ?' => $copy->getId()]);
        }
    }
    $db->delete($tagTable, ['tag_id = ?' => $tag]);
}
echo "Admin revision comparison, approval, scheduling, stale write protection and restoration passed.\n";
