<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use ThirdParty\BlogArticle\Model\Analytics\Consent;
use ThirdParty\BlogArticle\Model\Analytics\Window;

final class BlogAnalyticsTest extends TestCase
{
    public function testEachStageIsCountedOnceAndOnlyForTheMatchingProductAndQuote(): void
    {
        $window = new Window([], 1704067200);
        $day = ['event_day' => '2024-01-01'];
        self::assertSame($day + ['impressions' => 1], $window->record(1, 10, 9, 'impression'));
        self::assertSame([], $window->record(1, 10, 9, 'impression'));
        self::assertSame(0, $window->clickedPost(1, 9));
        self::assertSame($day + ['clicks' => 1], $window->record(1, 10, 9, 'click'));
        self::assertSame([], $window->record(1, 10, 9, 'click'));
        self::assertSame(0, $window->clickedPost(2, 9));
        self::assertSame(0, $window->clickedPost(1, 5));
        self::assertSame(10, $window->clickedPost(1, 9));
        self::assertSame([], $window->record(1, 10, 9, 'order', 35));
        self::assertSame($day + ['carts' => 1], $window->record(1, 10, 9, 'cart', 35));
        self::assertSame([], $window->record(1, 10, 9, 'cart', 35));
        self::assertSame(0, $window->addedPost(1, 9, 36));
        self::assertSame(0, $window->addedPost(1, 4, 35));
        self::assertSame(0, $window->addedPost(2, 9, 35));
        self::assertSame(10, $window->addedPost(1, 9, 35));
        self::assertSame([], $window->record(1, 10, 9, 'order', 36));
        self::assertSame($day + ['orders' => 1], $window->record(1, 10, 9, 'order', 35));
        self::assertSame([], $window->record(1, 10, 9, 'order', 35));
    }

    public function testLastClickWinsAndLaterViewsCannotStealCartCredit(): void
    {
        $window = new Window([], 1704067200);
        $window->record(1, 1, 9, 'click');
        $window->record(1, 2, 9, 'click');
        self::assertSame(2, $window->clickedPost(1, 9));
        $window->record(1, 1, 9, 'click');
        self::assertSame(1, $window->clickedPost(1, 9));
        $window->record(1, 1, 9, 'cart', 44);
        $window->record(1, 2, 9, 'click');
        self::assertSame(1, $window->addedPost(1, 9, 44));
        $window->record(1, 2, 9, 'cart', 44);
        self::assertSame(2, $window->addedPost(1, 9, 44));
    }

    public function testDirectAddDoesNotInventAClickOrDoubleCountALateView(): void
    {
        $window = new Window([], 1704067199);
        self::assertSame(
            ['event_day' => '2023-12-31', 'impressions' => 1, 'carts' => 1],
            $window->record(1, 2, 3, 'cart', 99)
        );
        self::assertSame([], $window->record(1, 2, 3, 'impression'));
        self::assertSame(0, $window->clickedPost(1, 3));
        $next = new Window($window->state(), 1704067201);
        self::assertSame(
            ['event_day' => '2023-12-31', 'orders' => 1],
            $next->record(1, 2, 3, 'order', 99)
        );
        $expired = new Window($next->state(), 1704067199 + Window::TTL);
        self::assertSame([], $expired->state());
        self::assertSame(0, $expired->addedPost(1, 3, 99));
        self::assertSame([], $expired->record(1, 2, 3, 'order', 99));
    }

    public function testUnknownEventsAndExcessivePairsCannotGrowSessionState(): void
    {
        $window = new Window([], 1704067200);
        foreach (['cart', 'order', 'fake', 'impressions'] as $invalid) {
            self::assertSame([], $window->record(1, 4, 9, $invalid));
        }
        self::assertSame([], $window->record(0, 1, 2, 'click'));
        self::assertSame([], $window->record(1, 0, 2, 'click'));
        self::assertSame([], $window->record(1, 1, -2, 'click'));
        for ($i = 1; $i <= 110; ++$i) {
            $window->record(1, 4, $i, 'impression');
        }
        self::assertCount(100, $window->state());
        self::assertSame(1, $window->record(1, 4, 35, 'click')['clicks']);
    }

    public function testPositiveWebsiteConsentIsRequiredAndExplicitDenialWins(): void
    {
        $yes = '{"7":1}';
        self::assertFalse(Consent::granted(7, null, null, false));
        self::assertFalse(Consent::granted(7, 'malformed', null, false));
        self::assertFalse(Consent::granted(7, $yes, '{"7":0}', false));
        self::assertFalse(Consent::granted(7, $yes, 'broken', false));
        self::assertFalse(Consent::granted(8, $yes, null, false));
        self::assertFalse(Consent::granted(7, null, $yes, true));
        self::assertTrue(Consent::granted(7, null, $yes, false));
        self::assertTrue(Consent::granted(7, $yes, null, true));
        self::assertTrue(Consent::granted(7, $yes, $yes, true));
    }
}
