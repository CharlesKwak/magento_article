<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use ThirdParty\BlogArticle\Model\ResourceModel\Post\CollectionFactory;
use ThirdParty\BlogArticle\Model\UrlKeyGenerator;

class UrlKeyGeneratorTest extends TestCase
{
    public function testReservedKeysAndKoreanTitlesGetRoutableSlugs(): void
    {
        $collection = new class {
            public function addFieldToFilter($name, $value) {}
            public function getSize(): int { return 0; }
        };
        $factory = $this->createMock(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);
        $generator = new UrlKeyGenerator($factory);
        $this->assertSame('post-1', $generator->generate('첫 글'));
        $this->assertSame('rss-1', $generator->generate('RSS'));
        $this->assertSame('search', $generator->generate('search', 7));
    }

    public function testSlugifyProducesUrlSafeKey(): void
    {
        $collectionFactory = $this->createMock(CollectionFactory::class);
        $generator = new UrlKeyGenerator($collectionFactory);

        $method = new ReflectionMethod(UrlKeyGenerator::class, 'slugify');
        // ReflectionMethod::setAccessible() is a no-op since PHP 8.1; omit for 8.5+.

        $this->assertSame('welcome-to-the-blog', $method->invoke($generator, 'Welcome to the blog'));
        $this->assertSame('hello-world', $method->invoke($generator, '  Hello___World!! '));
        $this->assertSame('', $method->invoke($generator, '***'));
    }
}
