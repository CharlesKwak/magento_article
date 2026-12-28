<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Catalog;

use InvalidArgumentException;

/** Store-view labels and unit suffixes are editorial choices. Catalog values are never converted. */
final class ComparisonProfiles
{
    public static function parse(string $json): array
    {
        if (trim($json) === '') {
            return [];
        }
        $profiles = json_decode($json, true, 8);
        if (strlen($json) > 65535 || !is_array($profiles) || !array_is_list($profiles) || count($profiles) > 100) {
            throw new InvalidArgumentException();
        }
        $result = [];
        foreach ($profiles as $profile) {
            $id = $profile['category'] ?? null;
            $attributes = $profile['attributes'] ?? null;
            $rules = $profile['rules'] ?? [];
            if (!is_int($id) || $id < 0 || isset($result[$id])
                || !is_array($attributes) || count($attributes) < 1 || count($attributes) > 5
                || !is_array($rules) || !array_is_list($rules) || count($rules) > 5) {
                throw new InvalidArgumentException();
            }
            foreach ($attributes as $code => $unit) {
                if (!is_string($code) || !preg_match('/^[a-z][a-z0-9_]{0,59}$/D', $code)
                    || !is_string($unit) || !preg_match('/^[\pL\pN°%\/²³ .-]{0,16}$/uD', $unit)) {
                    throw new InvalidArgumentException();
                }
            }
            foreach ($rules as $rule) {
                $code = $rule['attribute'] ?? null;
                $label = $rule['label'] ?? null;
                $value = $rule['value'] ?? null;
                if (!is_string($code) || !isset($attributes[$code])
                    || !in_array($rule['operator'] ?? null, ['eq', 'gte', 'lte'], true)
                    || !is_string($label) || !trim($label) || mb_strlen($label) > 100
                    || !(is_int($value) || is_float($value) || is_string($value))
                    || trim((string) $value) === '' || mb_strlen((string) $value) > 100
                    || ($rule['operator'] !== 'eq' && !is_numeric($value))) {
                    throw new InvalidArgumentException();
                }
            }
            $result[$id] = ['attributes' => $attributes, 'rules' => $rules];
        }
        return $result;
    }

    /** The first matching, explicitly assigned category wins. Default never outranks a category. */
    public static function choose(array $profiles, array $categoryLists): ?array
    {
        $common = $categoryLists ? array_intersect(...array_values($categoryLists)) : [];
        foreach ($profiles as $id => $profile) {
            if ($id && in_array($id, $common, true)) {
                return $profile;
            }
        }
        return $profiles[0] ?? null;
    }

    /** Only evaluated against visible attributes. Missing data cannot match a rule. */
    public static function match(array $rule, string $value): bool
    {
        if ($value === '') {
            return false;
        }
        return match ($rule['operator']) {
            'eq' => $value === (string) $rule['value'],
            'lte' => is_numeric($value) && (float) $value <= (float) $rule['value'],
            'gte' => is_numeric($value) && (float) $value >= (float) $rule['value'],
            default => false,
        };
    }
}
