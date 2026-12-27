<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use ThirdParty\BlogArticle\Block\Post\View;
use ThirdParty\BlogArticle\Model\Config;
use ThirdParty\BlogArticle\Model\FeaturedImageUploader;
use ThirdParty\BlogArticle\Model\Import\MediaMap;
use ThirdParty\BlogArticle\Model\Post;

final class ArticleImagesTest extends TestCase
{
    public function testMigratedImagePreservesAltCaptionAndInlineProducts(): void
    {
        $input = '<h2 id="Guide">차 &amp; tea</h2><figure class="legacy">'
            . '<img src="https://old.example/tea.jpg" width="600" height="400" '
            . 'alt="Tea &quot;leaf&quot; &amp; cup" onerror="attack()" srcset="attack.jpg">'
            . '<figcaption>Green <strong>tea</strong></figcaption></figure>'
            . '<p>[blog-products]</p><p>[blog-products]</p>';
        $media = new MediaMap(['https://old.example/tea.jpg' => 'https://cdn.example/tea.webp?x=4&y=2']);
        $view = $this->view($media->apply(['content' => $input])['content']);
        $expected = '<h2 id="guide">차 &amp; tea</h2><figure>'
            . '<img src="https://cdn.example/tea.webp?x=4&amp;y=2" alt="Tea &quot;leaf&quot; &amp; cup" '
            . 'width="600" height="400" loading="lazy" decoding="async">'
            . '<figcaption>Green <strong>tea</strong></figcaption></figure><section>cards</section>';
        self::assertSame($expected, $view->getPreparedContentHtml());
        self::assertSame([['id' => 'guide', 'level' => 2, 'text' => '차 & tea']], $view->getTocItems());
        self::assertSame('', $view->getProductCardsHtml());
    }

    public function testLocalMediaIsResolvedWithStoreBaseAndExplicitLoadingRespected(): void
    {
        $input = '<img src="/media/blogarticle/posts/tea.jpg" height="0" width="1px" loading="eager">'
            . '<img src="{{media url=&quot;wysiwyg/tea.png&quot;}}" loading="lazy">'
            . '<img src="catalog/product/t/e/tea.gif">';
        self::assertSame(
            '<img src="https://shop.example/media/blogarticle/posts/tea.jpg" alt="" loading="eager">'
            . '<img src="https://shop.example/media/wysiwyg/tea.png" alt="">'
            . '<img src="https://shop.example/media/catalog/product/t/e/tea.gif" alt="">',
            $this->view($input, false)->getPreparedContentHtml()
        );
    }

    public function testRejectsUntrustedSourcesTraversalAndActiveContent(): void
    {
        $input = '<p style="background:url(attack)">Text</p>';
        foreach ([
            'javascript:alert(1)', 'data:image/png;base64,evil', '//other.example/image.jpg',
            'https://user@cdn.example/tea.jpg', 'https://cdn.example/tea.svg', 'https://cdn.example/app.php',
            '/admin/private.png', '/media/private/test.jpg', 'blogarticle/../secret.jpg',
            'blogarticle/%2e%2e/secret.jpg', 'blogarticle/x%2fsecret.jpg', 'blogarticle/x%5Csecret.jpg',
            '{{block class="Example"}}', 'javascript&colon;alert(1)',
        ] as $src) {
            $input .= '<img src="' . $src . '" onerror="attack()">';
        }
        $input .= '<object><img src="blogarticle/hidden.jpg"></object><script>alert(1)</script>'
            . '<svg><image href="javascript:alert(1)"></image></svg><iframe>secret</iframe>'
            . '<a href="java&#x09;script:alert(1)">Unsafe</a>'
            . '<a href="javascript&amp;colon;alert(1)">Encoded</a>'
            . '<a href="/read" onclick="attack()" title="A &quot;link&quot;">Safe</a>';
        self::assertSame(
            '<p>Text</p>UnsafeEncoded<a href="/read" title="A &quot;link&quot;">Safe</a>',
            $this->view($input)->getPreparedContentHtml()
        );
    }

    public function testNoImageContentDoesNotRequestAForbiddenMagentoTag(): void
    {
        $view = $this->view('<p>&lt;img src=&quot;fake.jpg&quot;&gt;</p>');
        self::assertNotContains('img', $view->getAllowedContentTags());
        self::assertSame('<p>&lt;img src=&quot;fake.jpg&quot;&gt;</p>', $view->getPreparedContentHtml());
    }

    private function view(string $content, bool $lazy = true): View
    {
        $view = new class ($content, $lazy) extends View {
            public function __construct(private string $content, private bool $lazy) {}
            public function getPost() { return new Post(['id' => 3, 'content' => $this->content]); }
            public function getChildHtml($name) { return '<section>cards</section>'; }
            public function isLazyLoadImagesEnabled(): bool { return $this->lazy; }
            public function escapeHtml($value, $allowed = [])
            {
                if (in_array('img', $allowed, true)) {
                    throw new LogicException('Magento Escaper rejects img.');
                }
                return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            }
            public function escapeUrl($value) { return $this->escapeHtml($value); }
            public function escapeHtmlAttr($value) { return $this->escapeHtml($value); }
        };
        $uploader = $this->createStub(FeaturedImageUploader::class);
        $uploader->method('resolveUrl')->willReturnCallback(static fn (?string $src): string =>
            preg_match('~^https?://~i', $src) ? $src : 'https://shop.example/media/' . preg_replace('~^/?media/~', '', $src)
        );
        (new ReflectionProperty(View::class, 'imageUploader'))->setValue($view, $uploader);
        $config = $this->createStub(Config::class);
        $config->method('isTocEnabled')->willReturn(true);
        $config->method('getTocMinHeadings')->willReturn(1);
        (new ReflectionProperty(View::class, 'config'))->setValue($view, $config);
        return $view;
    }
}
