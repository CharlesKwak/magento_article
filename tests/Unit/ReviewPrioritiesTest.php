<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use ThirdParty\BlogArticle\Model\Analytics\ReviewPriorities;
use ThirdParty\BlogArticle\Model\Health\Report;

final class ReviewPrioritiesTest extends TestCase
{
    public function testRanksCurrentCatalogProblemsBeforeOtherWarningsAndClickLossAlone(): void
    {
        $health = $this->createMock(Report::class);
        $health->expects(self::once())->method('forArticles')
            ->with(4, [9, 6, 3, 8, 5, 7])
            ->willReturn([
                $this->article(9),
                $this->article(8, 'Review age'),
                $this->article(5, 'Stock', 'stock'),
                $this->article(3, 'Check price'),
                $this->article(7, 'Disabled', 'disabled'),
                $this->article(99, 'Unrelated')
            ]);

        $rows = (new ReviewPriorities($health))->forTrends(4, [
            $this->trend(8, 10, 5),
            $this->trend(7, 1, 0),
            $this->trend(9, 100, 5),
            $this->trend(3, 6, 1),
            $this->trend(5, 3, 0),
            $this->trend(6, 20, 0), // No longer visible in the storefront.
            $this->trend(2, 9, 9),
            $this->trend(1, 1, 20)
        ]);

        self::assertSame([5, 7, 3, 8, 9], array_column($rows, 'id'));
        self::assertSame([1, 1, 2, 2, 3], array_column($rows, 'priority'));
        self::assertSame([3, 1, 5, 5, 95], array_column($rows, 'lost'));
        self::assertSame([1, 1, 0, 0, 0], array_column($rows, 'product_problems'));
        self::assertSame(['Stock'], $rows[0]['issues']);
        self::assertSame('Article 5', $rows[0]['title']);
        self::assertSame(3, $rows[0]['prior_clicks']);
        self::assertSame(0, $rows[0]['clicks']);
    }

    public function testBoundsHealthWorkBeforeInspectionWithDeterministicTies(): void
    {
        $health = $this->createMock(Report::class);
        $health->expects(self::once())->method('forArticles')
            ->with(12, [21, ...range(1, 19)])->willReturn([]);
        $rows = [];
        foreach (range(21, 1) as $id) {
            $rows[] = $this->trend($id, $id === 21 ? 30 : 20, 0);
        }
        self::assertSame([], (new ReviewPriorities($health))->forTrends(12, $rows));
    }

    public function testNoCatalogReadsWithoutStoreOrDecline(): void
    {
        $health = $this->createMock(Report::class);
        $health->expects(self::never())->method('forArticles');
        $queue = new ReviewPriorities($health);
        self::assertSame([], $queue->forTrends(0, [$this->trend(1, 3, 0)]));
        self::assertSame([], $queue->forTrends(1, []));
        self::assertSame([], $queue->forTrends(1, [$this->trend(0, 20, 1), $this->trend(1, 1, 2)]));
    }

    private function trend(int $id, int $prior, int $current): array
    {
        return ['post_id' => (string) $id, 'clicks' => (string) $current, 'prior_clicks' => (string) $prior];
    }

    private function article(int $id, string $warning = '', ?string $problem = null): array
    {
        return [
            'id' => $id,
            'title' => 'Article ' . $id,
            'products' => [['problem' => $problem], ['problem' => null]],
            'issues' => $warning === '' ? [] : [$warning]
        ];
    }
}
