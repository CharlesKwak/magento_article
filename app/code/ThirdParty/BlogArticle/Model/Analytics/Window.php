<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Analytics;

/**
 * A fixed 30-minute window per store, article and catalog product.
 * Keep the bounded history only in the existing storefront session.
 */
final class Window
{
    public const TTL = 1800;
    private const MAX_PAIRS = 100;

    private array $entries = [];

    public function __construct(array $entries, private int $now)
    {
        foreach ($entries as $key => $row) {
            if ($row['start'] > $now - self::TTL && $row['start'] <= $now) {
                $this->entries[$key] = $row;
            }
        }
    }

    public function state(): array
    {
        return $this->entries;
    }

    /** Attribute a product-page add to the latest article click on that product. */
    public function clickedPost(int $store, int $product): int
    {
        return $this->lastPost($store, $product, 'click');
    }

    /** An order must contain the product in the same quote that earned the cart credit. */
    public function addedPost(int $store, int $product, int $quote): int
    {
        return $quote > 0 ? $this->lastPost($store, $product, 'cart', $quote) : 0;
    }

    private function lastPost(int $store, int $product, string $stage, int $quote = 0): int
    {
        $post = $latest = 0;
        foreach ($this->entries as $row) {
            if ($row['store'] === $store && $row['product'] === $product && ($row[$stage] ?? 0) > $latest
                && (!$quote || $row['quote'] === $quote)
            ) {
                $post = $row['post'];
                $latest = $row[$stage];
            }
        }
        return $post;
    }

    /**
     * Return only newly earned counters. A direct cart action implies a view,
     * but does not imply that the visitor followed the product link.
     */
    public function record(int $store, int $post, int $product, string $event, int $quote = 0): array
    {
        if (min($store, $post, $product) <= 0 || !in_array($event, ['impression', 'click', 'cart', 'order'], true)
            || (($event === 'cart' || $event === 'order') && $quote <= 0)
        ) {
            return [];
        }
        $key = "$store:$post:$product";
        if (!isset($this->entries[$key]) && count($this->entries) >= self::MAX_PAIRS) {
            return [];
        }
        $row = $this->entries[$key] ?? compact('store', 'post', 'product') + ['start' => $this->now];
        if ($event === 'order' && (!isset($row['cart']) || $row['quote'] !== $quote)) {
            return [];
        }

        // Keep a sequence for two different clicks within the same second.
        if ($event === 'cart' || $event === 'click') {
            $sequence = max(array_column($this->entries, $event) ?: [0]) + 1;
        }
        $increments = [];
        if (!isset($row['impression'])) {
            $increments['impressions'] = 1;
            $row['impression'] = 1;
        }
        if (!isset($row[$event])) {
            $increments[$event . 's'] = 1;
        }
        if ($event === 'cart') {
            $row['quote'] = $quote;
        }
        $row[$event] = $sequence ?? 1;
        $this->entries[$key] = $row;
        return $increments === [] ? [] : ['event_day' => gmdate('Y-m-d', $row['start'])] + $increments;
    }
}
