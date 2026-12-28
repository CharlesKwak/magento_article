<?php
declare(strict_types=1);

use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use ThirdParty\BlogArticle\Model\Revision\Snapshot;

final class RevisionSnapshotTest extends TestCase
{
    private function example(): array
    {
        return [
            'scope' => ['store_id' => 1, 'post_id' => 4, 'url_key' => 'test'],
            'fields' => Snapshot::fields(['title' => 'Original', 'content' => '<p>Body</p>'], []),
            'category_id' => 5, 'tag_ids' => [3, 9], 'product_ids' => [24, 2],
            'studio' => ['wireframe' => ['blocks' => []]]
        ];
    }

    public function testRejectsIdentityOverridesAndPreservesUnspecifiedFields(): void
    {
        $live = $this->example();
        $fields = Snapshot::fields([
            'post_id' => 34, 'store_id' => 2, 'is_active' => false, 'url_key' => 'other',
            'title' => 'Updated', 'view_count' => 25, 'published_at' => '2028-01-01 13:00:00'
        ], $live['fields']);
        self::assertSame('Updated', $fields['title']);
        self::assertSame('<p>Body</p>', $fields['content']);
        self::assertSame(array_keys(Snapshot::FIELDS), array_keys($fields));
        $this->expectException(LocalizedException::class);
        Snapshot::fields(['content' => '   '], $live['fields']);
    }

    public function testFingerprintsDetectScopeAndStateChangesButIgnoreUnorderedLinksAndPriceRefresh(): void
    {
        $live = $this->example();
        $hash = Snapshot::fingerprint($live);
        $live['tag_ids'] = [9, 3];
        $live['product_ids'] = [2, 24];
        $live['catalog'] = [3 => ['price' => 99.95]];
        self::assertSame($hash, Snapshot::fingerprint($live));
        foreach (['scope', 'studio', 'category_id', 'tag_ids', 'product_ids', 'fields'] as $key) {
            $change = $live;
            $change[$key] = [];
            self::assertNotSame($hash, Snapshot::fingerprint($change), $key);
        }
    }

    public function testComparisonIncludesOnlyModifiedFieldsAndRelations(): void
    {
        $live = $this->example();
        $draft = $live;
        $draft['fields']['title'] = 'New';
        $draft['product_ids'] = [2];
        $draft['studio'] = null;
        self::assertSame([
            'title' => ['Original', 'New'],
            'product_ids' => [[24, 2], [2]],
            'studio' => [$live['studio'], null]
        ], Snapshot::differences($live, $draft));
    }

    public function testUtcScheduleValidation(): void
    {
        $now = '2026-03-15 11:00:00';
        self::assertNull(Snapshot::schedule('', $now));
        self::assertSame('2026-03-15 11:01:00', Snapshot::schedule('2026-03-15T11:01', $now));
        foreach (['2026-04-31 12:00:00', $now, '2025-01-01 00:00', '2039-02-01T04:00'] as $input) {
            try {
                Snapshot::schedule($input, $now);
                self::fail('Accepted invalid scheduled time ' . $input);
            } catch (LocalizedException $e) {
                self::assertStringContainsString('UTC', $e->getMessage());
            }
        }
    }
}
