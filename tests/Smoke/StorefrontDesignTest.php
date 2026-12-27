<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class StorefrontDesignTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../app/code/ThirdParty/BlogArticle/view/frontend/';

    private function styles(): string
    {
        $sheets = glob(self::ROOT . 'web/css/blogarticle*.css');
        return implode("\n", array_map('file_get_contents', $sheets));
    }

    private function luminance(string $hex): float
    {
        $rgb = array_map(static function (string $pair): float {
            $value = hexdec($pair) / 255;
            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split($hex, 2));
        return 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2];
    }

    public function testStorefrontPaletteContrast(): void
    {
        preg_match_all('/--blog-([a-z-]+):\s*#([0-9a-f]{6});/i', $this->styles(), $matches);
        $colors = array_combine($matches[1], $matches[2]);

        // The same ratios cover reversed white-on-accent buttons and selected suggestions.
        $pairs = [
            'paper' => ['ink', 'text', 'muted', 'accent', 'hover', 'control'],
            'surface' => ['ink', 'text', 'muted', 'accent', 'hover', 'control', 'error'],
            'mark' => ['ink'],
        ];
        foreach ($pairs as $background => $foregrounds) {
            foreach ($foregrounds as $foreground) {
                $a = $this->luminance($colors[$foreground]);
                $b = $this->luminance($colors[$background]);
                $ratio = (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
                $this->assertGreaterThanOrEqual(4.5, $ratio, "$foreground on $background");
            }
        }
    }

    public function testTypeAndSpacingScales(): void
    {
        $css = $this->styles();
        preg_match_all('/--blog-type-[\w-]+:\s*(\d+)px;/', $css, $type);
        $this->assertSame([14, 16, 18, 24, 36, 56], array_map('intval', $type[1]));
        preg_match_all('/--blog-space-(\d+):\s*(\d+)px;/', $css, $space);
        $this->assertNotEmpty($space[1]);
        foreach ($space[1] as $index => $step) {
            $this->assertSame(4 * (int) $step, (int) $space[2][$index]);
        }
        $this->assertDoesNotMatchRegularExpression('/font-size:\s*(?!\s|var\(--blog-type-|inherit)/', $css);
        $this->assertDoesNotMatchRegularExpression('/(?:margin|padding|gap)[\w-]*:[^;{}]*\d(?:px|rem|em)\b/', $css);
    }

    public function testLayoutHandlesLoadTheStylesForTheirOwnFeatures(): void
    {
        foreach ([
            'default' => ['-base'],
            'blog_index_index' => ['', '-search', '-list'],
            'blog_post_view' => ['', '-search', '-post', '-comments', '-toc', '-progress'],
        ] as $handle => $suffixes) {
            $layout = simplexml_load_file(self::ROOT . "layout/$handle.xml");
            $sources = array_map('strval', $layout->xpath('//head/css/@src'));
            foreach ($suffixes as $suffix) {
                $name = "css/blogarticle$suffix.css";
                $this->assertContains('ThirdParty_BlogArticle::' . $name, $sources, $handle);
                $this->assertFileExists(self::ROOT . "web/$name");
            }
        }
    }

    public function testListRendersAllSections(): void
    {
        $list = file_get_contents(self::ROOT . 'templates/article.phtml');
        foreach (['search', 'filters', 'cards', 'pager'] as $name) {
            $this->assertStringContainsString("ThirdParty_BlogArticle::list/{$name}.phtml", $list);
            $this->assertFileExists(self::ROOT . "templates/list/{$name}.phtml");
        }
    }

    public function testCurrentSelectionsAndCardMetadataAreLabels(): void
    {
        $filters = file_get_contents(self::ROOT . 'templates/list/filters.phtml');
        $pager = file_get_contents(self::ROOT . 'templates/list/pager.phtml');
        $cards = file_get_contents(self::ROOT . 'templates/list/cards.phtml');
        $this->assertStringContainsString('<span aria-current="true">', $filters);
        $this->assertStringContainsString('<strong aria-current="page">', $pager);
        $this->assertStringContainsString('<span class="blog-tag">', $cards);
        $this->assertStringContainsString('<span class="blog-category">', $cards);
        $this->assertStringContainsString('<a class="blog-read-more" href=', $cards);
        $this->assertStringContainsString('grid-template-rows: subgrid', $this->styles());
        $this->assertDoesNotMatchRegularExpression(
            '/\.(?:blog-post-summary|blog-meta|blog-tag|blog-rail-count|blog-category):hover/',
            $this->styles()
        );
    }

    public function testStorefrontTemplatesAvoidInlineStyles(): void
    {
        $templates = array_merge(
            glob(self::ROOT . 'templates/*.phtml'),
            glob(self::ROOT . 'templates/*/*.phtml')
        );
        $this->assertNotEmpty($templates);
        foreach ($templates as $template) {
            $this->assertStringNotContainsString(' style=', file_get_contents($template), $template);
        }
    }
}
