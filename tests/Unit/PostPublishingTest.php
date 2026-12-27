<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use ThirdParty\BlogArticle\Model\Post;
use ThirdParty\BlogArticle\Model\PublicationDate;

class PostPublishingTest extends TestCase
{
    public function testOptionalUtcFormInputAndExistingSqlTimestamps(): void
    {
        $this->assertNull(PublicationDate::normalize(' '));
        $this->assertSame('2028-02-29 10:30:00', PublicationDate::normalize('2028-02-29T10:30'));
        $this->assertSame('2027-01-01 00:00:01', PublicationDate::normalize('2027-01-01 00:00:01'));
    }

    public function testPublicationTimestampBounds(): void
    {
        foreach (['1970-01-01 00:00:01', '2038-01-19 03:14:07'] as $value) {
            $this->assertSame($value, PublicationDate::normalize($value));
        }
        foreach (['1970-01-01 00:00:00', '2038-01-19 03:14:08'] as $value) {
            try {
                PublicationDate::normalize($value);
                $this->fail('Accepted an out-of-range timestamp.');
            } catch (InvalidArgumentException $e) {
                $this->assertSame('Invalid UTC publication date.', $e->getMessage());
            }
        }
    }

    public function testCalendarRolloverIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PublicationDate::normalize('2027-02-29T00:00');
    }

    public function testInvalidTimeIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PublicationDate::normalize('2027-03-01T24:00');
    }

    public function testSeoDescriptionUsesExplicitValueThenExcerptThenContent(): void
    {
        $post = new Post([
            'meta_description' => 'Manual text',
            'excerpt' => '  <b>첫</b>   글 &amp; 설명  ',
            'content' => str_repeat('글', 201),
        ]);
        $this->assertSame('Manual text', $post->getSeoDescription());
        $post->setMetaDescription('');
        $this->assertSame('첫 글 & 설명', $post->getSeoDescription());
        $post->setExcerpt('');
        $this->assertSame(str_repeat('글', 200), $post->getSeoDescription());
        $post->setExcerpt('<span data-nosnippet>private</span>');
        $post->setContent('<p>Public</p><p hidden>private</p><script>private()</script><p>text</p>');
        $this->assertSame('Public text', $post->getSeoDescription());
    }
}
