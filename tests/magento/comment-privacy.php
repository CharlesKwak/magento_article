<?php
declare(strict_types=1);

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Framework\Webapi\ServiceOutputProcessor;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Api\CommentRepositoryInterface;
use ThirdParty\BlogArticle\Api\Data\CommentInterface;
use ThirdParty\BlogArticle\Model\CommentNotifier;
use ThirdParty\BlogArticle\Model\Config;
use ThirdParty\BlogArticle\Model\PostFactory;
use ThirdParty\BlogArticle\Model\Resolver\PostComments;
use ThirdParty\BlogArticle\Model\Resolver\PostCommentsConnection;
use ThirdParty\BlogArticle\Model\Resolver\SubmitBlogComment;

if (PHP_SAPI !== 'cli' || getenv('BLOG_INTEGRATION_FIXTURE') !== 'yes') {
    throw new RuntimeException('Use the disposable Magento test service.');
}
require getcwd() . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('webapi_rest');
$om->configure($om->get(ConfigLoaderInterface::class)->load('webapi_rest'));
$check = static function (bool $ok, string $why): void {
    if (!$ok) {
        throw new RuntimeException('Comment privacy: ' . $why);
    }
};
$posts = $om->get(PostFactory::class);
$storeId = (int) $posts->create()->load('blog-test-guide', 'url_key')->getStoreId();
$check($storeId > 0, 'Run the catalog fixture first.');
$om->get(StoreManagerInterface::class)->setCurrentStore($storeId);
$config = $om->get(Config::class);
$check($config->isCommentsEnabled() && !$config->isCommentsAutoApprove(), 'Expected moderated comments.');
$check(!$config->isRecaptchaEnabled(), 'The fixture must not contact a verification provider.');

// Keep the internal moderation path observable without creating a real mail transport.
$notifier = new class extends CommentNotifier {
    public array $notices = [];
    public function __construct() {}
    public function notify(CommentInterface $comment): void
    {
        $this->notices[(int) $comment->getCommentId()] = $comment->getAuthorEmail();
    }
};
$repository = $om->create(CommentRepositoryInterface::class, ['notifier' => $notifier]);
$output = $om->get(ServiceOutputProcessor::class);
$rest = static fn(string $method, $result) => $output->process($result, CommentRepositoryInterface::class, $method);
$public = static function (array $row, int $id, string $author) use ($check): void {
    $check($id > 0 && (int) $row['comment_id'] === $id && $row['author_name'] === $author, 'Wrong public comment.');
    $check(($row['author_email'] ?? null) === null, 'Public author_email must be null or omitted.');
    $check(!str_contains(json_encode($row, JSON_THROW_ON_ERROR), '@example.invalid'), 'Email in public response.');
};
// These resolvers read only their parent and argument arrays. No HTTP request or GraphQL server is needed.
$info = (new ReflectionClass(ResolveInfo::class))->newInstanceWithoutConstructor();
$db = $om->get(ResourceConnection::class)->getConnection();
$db->beginTransaction();
try {
    $post = $posts->create()->setData([
        'title' => 'Comment privacy fixture', 'url_key' => 'comment-privacy-' . bin2hex(random_bytes(5)),
        'content' => '<p>Test article</p>', 'is_active' => 1, 'store_id' => $storeId
    ])->save();
    $postId = (int) $post->getId();
    $input = $om->create(CommentInterface::class);
    $input->setPostId($postId)->setAuthorName('Reader')->setAuthorEmail('reader@example.invalid')
        ->setContent('Does this guide cover smaller rooms?');
    $submitted = $repository->submit($input);
    $rootId = (int) $submitted->getCommentId();
    $check($submitted->getAuthorEmail() === null, 'Public submit DTO retained an email.');
    $public($rest('submit', $submitted), $rootId, 'Reader');
    $repository->approve($rootId);

    $resolver = $om->create(SubmitBlogComment::class, ['commentRepository' => $repository]);
    $reply = $resolver->resolve(new Field('submitBlogComment', 'BlogComment', false, false), null, $info, null, [
        'post_id' => $postId, 'parent_id' => $rootId, 'author_name' => 'Editor',
        'author_email' => 'editor@example.invalid', 'content' => 'Yes, see the sizing table.'
    ]);
    $replyId = (int) $reply['comment_id'];
    $public($reply, $replyId, 'Editor');
    $check((int) $reply['parent_id'] === $rootId, 'Reply link lost.');
    $check($repository->getListByPostIdTotalCount($postId) === 1, 'Pending reply is visible.');

    $list = $repository->getListByPostId($postId);
    $check(count($list) === 1 && $list[0]->getAuthorEmail() === null, 'Public list DTO retained an email.');
    $public($rest('getListByPostId', $list)[0], $rootId, 'Reader');
    $parent = ['post_id' => $postId];
    $rows = $om->get(PostComments::class)->resolve(new Field('comments', 'BlogComment', false, true),
        null, $info, $parent);
    $check(count($rows) === 1, 'GraphQL moderation filter.');
    $public($rows[0], $rootId, 'Reader');

    $repository->approve($replyId);
    $connection = $om->get(PostCommentsConnection::class)->resolve(
        new Field('commentsConnection', 'BlogCommentList', false, false), null, $info, $parent, ['pageSize' => 2]
    );
    $check($connection['total_count'] === 2 && count($connection['items']) === 2, 'GraphQL connection count.');
    foreach ([$connection['items'], $rest('getListByPostId', $repository->getListByPostId($postId, 1, 2))] as $rows) {
        $byId = array_column($rows, null, 'comment_id');
        $public($byId[$rootId], $rootId, 'Reader');
        $public($byId[$replyId], $replyId, 'Editor');
    }

    $emails = [$rootId => 'reader@example.invalid', $replyId => 'editor@example.invalid'];
    $check($notifier->notices === $emails, 'Moderation notification lost an email.');
    $admin = $rest('getList', $repository->getList('all', $postId));
    $byId = array_column($admin, 'author_email', 'comment_id');
    foreach ($emails as $id => $email) {
        $check(($byId[$id] ?? null) === $email, 'Admin list lost an email.');
        $record = $rest('getById', $repository->getById($id));
        $check(($record['author_email'] ?? null) === $email, 'Admin detail lost an email.');
    }
} finally {
    $db->rollBack();
}
echo "Public REST and GraphQL comment privacy, replies and moderation passed.\n";
