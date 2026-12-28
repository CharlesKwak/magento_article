<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
class CommentsAndMutationsFilesTest extends TestCase
{
    public function testPublicCommentResolversKeepTheNullableEmailContract(): void
    {
        $root = dirname(__DIR__, 2) . '/app/code/ThirdParty/BlogArticle';
        $schema = file_get_contents($root . '/etc/schema.graphqls');
        self::assertMatchesRegularExpression('/type BlogComment\s*\{[^}]*author_email:\s*String(?![!\w])/', $schema);
        foreach (['PostComments', 'PostCommentsConnection', 'SubmitBlogComment'] as $name) {
            $resolver = file_get_contents($root . '/Model/Resolver/' . $name . '.php');
            self::assertStringContainsString("'author_email' => null", $resolver, $name);
            self::assertStringNotContainsString('getAuthorEmail(', $resolver, $name);
        }
    }

    public function testCommentAndMutationFilesExist(): void
    {
        $root = dirname(__DIR__, 2) . '/app/code/ThirdParty/BlogArticle';
        foreach ([
            '/Setup/Patch/Schema/AddCommentSupport.php',
            '/Model/CommentRepository.php',
            '/Controller/Comment/Post.php',
            '/Controller/Adminhtml/Comment/Index.php',
            '/Model/Resolver/CreateBlogPost.php',
            '/Model/Resolver/SubmitBlogComment.php',
            '/view/adminhtml/ui_component/blogarticle_comment_listing.xml',
        ] as $rel) {
            $this->assertFileExists($root . $rel, $rel);
        }
        $schema = file_get_contents($root . '/etc/schema.graphqls');
        $this->assertStringContainsString('createBlogPost', $schema);
        $this->assertStringContainsString('submitBlogComment', $schema);
    }
}
