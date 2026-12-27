<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model;

class PublicationDate
{
    // published_at is a MySQL TIMESTAMP stored in UTC.
    public const MIN = '1970-01-01 00:00:01';
    public const MAX = '2038-01-19 03:14:07';

    /** Normalize an optional UTC value from the Admin form without rolling invalid dates forward. */
    public static function normalize(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/D', $value)) {
            $value = str_replace('T', ' ', $value);
            if (strlen($value) === 16) {
                $value .= ':00';
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new \DateTimeZone('UTC'));
            if ($date && $date->format('Y-m-d H:i:s') === $value && $value >= self::MIN && $value <= self::MAX) {
                return $value;
            }
        }
        throw new \InvalidArgumentException('Invalid UTC publication date.');
    }
}
