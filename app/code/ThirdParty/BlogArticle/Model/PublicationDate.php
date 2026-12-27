<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model;

class PublicationDate
{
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
            if ($date && $date->format('Y-m-d H:i:s') === $value) {
                return $value;
            }
        }
        throw new \InvalidArgumentException('Invalid UTC publication date.');
    }
}
