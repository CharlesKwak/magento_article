<?php
declare(strict_types=1);

use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use ThirdParty\BlogArticle\Model\Analytics\SearchActivity;
use ThirdParty\BlogArticle\Model\Editorial\Studio\PatternLibrary;

final class PatternsAndSearchTest extends TestCase
{
    public function testSearchPermitsMultilingualCatalogTermsWithinLimits(): void
    {
        foreach (['가방', 'Café crème', '2026 boots', 'Model-12-34', str_repeat('靴', 64)] as $term) {
            self::assertTrue(SearchActivity::safeTerm($term), $term);
        }
    }

    public function testSearchExcludesContactsLongNumbersAndInvalidInput(): void
    {
        foreach ([
            '', 'a', '1234', 'a@example.org', 'user 12-345', 'tel １２３４５', 'order 999999',
            '<b>coat</b>', "coat\n", "shoe\xFF", str_repeat('靴', 65)
        ] as $term) {
            self::assertFalse(SearchActivity::safeTerm($term), bin2hex($term));
        }
    }

    public function testPatternsOnlyRetainPortableFields(): void
    {
        $normalized = PatternLibrary::normalize([
            ['type' => 'hero_lead', 'id' => 'lib-1-v2-sec-1', 'heading' => '  Shoes ', 'level' => 3,
                'body' => '  Fit ', 'post_id' => 8, 'sku' => 'sku42', 'api_key' => 'secret', 'history' => ['old']],
            ['type' => 'rich_section', 'heading_level' => 3],
            ['type' => 'product_cards_slot', 'level' => 6, 'product_ids' => [42]]
        ]);
        self::assertSame([
            ['type' => 'hero_lead', 'heading' => 'Shoes', 'heading_level' => 3, 'body' => 'Fit'],
            ['type' => 'rich_section', 'heading' => '', 'heading_level' => 3, 'body' => ''],
            ['type' => 'product_cards_slot', 'heading' => '', 'heading_level' => 2, 'body' => '']
        ], $normalized);
        self::assertSame($normalized, PatternLibrary::normalize($normalized));
    }

    public function testPatternsRejectMalformedOversizeOrDuplicateProductSlots(): void
    {
        $block = ['type' => 'rich_section'];
        $slot = ['type' => 'product_cards_slot'];
        $maximum = $block + ['heading' => str_repeat('가', 240), 'body' => str_repeat('靴', 4000)];
        self::assertCount(50, PatternLibrary::normalize(array_fill(0, 50, $maximum)));
        foreach ([
            [], array_fill(0, 51, $block), [$slot, $block, $slot], [false], [['type' => 'unknown']],
            [$block + ['heading' => []]], [$block + ['body' => 7]],
            [$block + ['heading' => str_repeat('가', 241)]], [$block + ['body' => str_repeat('靴', 4001)]]
        ] as $index => $blocks) {
            try {
                PatternLibrary::normalize($blocks);
                self::fail('Accepted invalid template case ' . $index);
            } catch (LocalizedException $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
    }
}
