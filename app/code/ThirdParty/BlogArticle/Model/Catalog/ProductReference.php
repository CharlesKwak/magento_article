<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Catalog;

use Magento\Framework\Exception\LocalizedException;

final class ProductReference
{
    /** Reject malformed IDs before coercion can make them refer to other products. */
    public static function id(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || !ctype_digit((string) $value)) {
            throw new LocalizedException(__('Enter a positive product ID.'));
        }
        $id = filter_var(ltrim((string) $value, '0'), FILTER_VALIDATE_INT);
        if ($id === false || $id <= 0) {
            throw new LocalizedException(__('Enter a positive product ID.'));
        }
        return $id;
    }
}
