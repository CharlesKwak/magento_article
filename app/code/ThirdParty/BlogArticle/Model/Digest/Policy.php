<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Digest;

/** UTC boundaries are shared by all workers, regardless of the store's locale. */
final class Policy
{
    public const CONFIRM_SECONDS = 86400;
    public const WEEK_SECONDS = 604800;

    public static function weekBoundary(int $now): int
    {
        return (new \DateTimeImmutable('@' . $now))->modify('monday this week')->setTime(0, 0)->getTimestamp();
    }

    public static function email(string $email): ?string
    {
        $email = strtolower(trim($email));
        return strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    public static function validAction(string $action, string $token): bool
    {
        return in_array($action, ['confirm', 'unsubscribe'], true)
            && preg_match('/^[a-f0-9]{64}$/D', $token) === 1;
    }
}
