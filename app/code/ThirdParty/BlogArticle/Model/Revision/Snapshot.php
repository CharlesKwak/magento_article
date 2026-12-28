<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Revision;

use Magento\Framework\Exception\LocalizedException;
use ThirdParty\BlogArticle\Model\PublicationDate;

/** Only editorial fields are replaceable. Identity, publication scope and counters stay on the post. */
final class Snapshot
{
    public const FIELDS = [
        'title' => 255, 'author' => 255, 'content' => 65535, 'excerpt' => 1024,
        'featured_image' => 512, 'meta_title' => 255, 'meta_description' => 512, 'meta_robots' => 32
    ];

    public static function fields(array $input, array $previous): array
    {
        $result = [];
        foreach (self::FIELDS as $key => $limit) {
            $value = $input[$key] ?? $previous[$key] ?? '';
            if (!is_string($value) || ($key === 'content' ? strlen($value) : mb_strlen($value)) > $limit) {
                throw new LocalizedException(__('Invalid revision field %1.', $key));
            }
            $result[$key] = trim($value) === '' ? null : $value;
        }
        if ($result['title'] === null || $result['content'] === null) {
            throw new LocalizedException(__('Title and content are required.'));
        }
        if ($result['meta_robots'] !== ($previous['meta_robots'] ?? null)
            && !in_array($result['meta_robots'], [null, 'INDEX,FOLLOW', 'NOINDEX,FOLLOW', 'INDEX,NOFOLLOW', 'NOINDEX,NOFOLLOW'], true)
        ) {
            throw new LocalizedException(__('Invalid search visibility for this revision.'));
        }
        return $result;
    }

    public static function fingerprint(array $snapshot): string
    {
        unset($snapshot['hash'], $snapshot['catalog']);
        foreach (['tag_ids', 'product_ids'] as $key) {
            sort($snapshot[$key], SORT_NUMERIC);
        }
        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
    }

    /** Normalize UTC seconds or minutes and reject dates silently rolled over by PHP. */
    public static function schedule(string $input, string $now): ?string
    {
        try {
            $date = PublicationDate::normalize($input);
            if ($date === null || $date > $now) {
                return $date;
            }
        } catch (\InvalidArgumentException) {
            // Show the same message for invalid calendar dates and past schedules.
        }
        throw new LocalizedException(__('Use a future UTC time or leave it empty to publish now.'));
    }

    public static function differences(array $live, array $candidate): array
    {
        $values = static fn(array $state) => $state['fields'] + [
            'category_id' => $state['category_id'],
            'tag_ids' => $state['tag_ids'],
            'product_ids' => $state['product_ids'],
            'studio' => $state['studio']
        ];
        $draft = $values($candidate);
        $diff = [];
        foreach ($values($live) as $key => $old) {
            if ($old !== $draft[$key]) {
                $diff[$key] = [$old, $draft[$key]];
            }
        }
        return $diff;
    }
}
