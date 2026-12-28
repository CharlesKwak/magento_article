<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use ThirdParty\BlogArticle\Model\Digest\Policy;

final class DigestPolicyTest extends TestCase
{
    public function testIdentityAndActions(): void
    {
        self::assertSame('test+shop@example.com', Policy::email(' Test+shop@EXAMPLE.com '));
        self::assertNull(Policy::email("test@example.com\nBcc: test@evil.example"));
        self::assertNull(Policy::email('no-address'));
        $token = str_repeat('ab', 32);
        self::assertTrue(Policy::validAction('confirm', $token));
        self::assertTrue(Policy::validAction('unsubscribe', $token));
        self::assertFalse(Policy::validAction('subscribe', $token));
        self::assertFalse(Policy::validAction('confirm', $token . "\n"));
        self::assertFalse(Policy::validAction('confirm', str_repeat('z', 64)));
        self::assertFalse(Policy::validAction('unsubscribe', ''));
    }

    public function testWeeklyBoundaryIsMondayMidnightUtc(): void
    {
        $monday = strtotime('2026-12-28 00:00:00 UTC');
        self::assertSame($monday, Policy::weekBoundary($monday));
        self::assertSame($monday, Policy::weekBoundary(strtotime('2027-01-03 23:59:59 UTC')));
        self::assertSame($monday - Policy::WEEK_SECONDS, Policy::weekBoundary($monday - 1));
    }
}
