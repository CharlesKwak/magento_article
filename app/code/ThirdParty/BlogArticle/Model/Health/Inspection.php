<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Health;

use ThirdParty\BlogArticle\Model\Discovery\ArticleText;
use ThirdParty\BlogArticle\Model\Discovery\RobotsPolicy;

/** Pure checks. Never follow links or change catalog or article data. */
final class Inspection
{
    public function inspect(array $article, array $products, int $cutoff, bool $storeAllows): array
    {
        $issues = [];
        $updated = strtotime(($article['update_time'] ?: $article['creation_time']) . ' UTC');
        if ($updated && $updated < $cutoff) {
            $issues[] = (string) __('Review the age of this article.');
        }
        if (!$storeAllows || !RobotsPolicy::allowsDiscovery($article['meta_robots'] ?? null)) {
            $issues[] = (string) __('Discovery is restricted. Confirm this is intentional.');
        }
        if (!$products && str_contains($article['content'], '[blog-products]')) {
            $issues[] = (string) __('The product placeholder has no linked products.');
        }
        foreach ($products as $product) {
            $label = $product['sku'] ?? '#' . $product['id'];
            if (isset($product['problem'])) {
                $issues[] = match ($product['problem']) {
                    'missing' => (string) __('Product %1 was removed.', $label),
                    'disabled' => (string) __('Product %1 is disabled.', $label),
                    'website' => (string) __('Product %1 belongs to a different website.', $label),
                    'visibility' => (string) __('Product %1 is hidden from this catalog.', $label),
                    'stock' => (string) __('Product %1 is out of stock.', $label),
                    default => (string) __('Check the stock index for %1.', $label),
                };
                continue;
            }
            if (count($products) === 1 && isset($product['price'], $product['currency'])) {
                $amount = $this->mentionedPrice($article['content'], $product['currency']);
                if ($amount !== null && abs($amount - $product['price']) >= 0.005) {
                    $issues[] = (string) __(
                        'Check %1. Article mentions %2 %3, guest catalog price is %4 %3.',
                        $label,
                        $amount,
                        $product['currency'],
                        $product['price']
                    );
                }
            }
        }
        return $issues;
    }

    /** Only compare an unambiguous, explicitly denominated amount to a single linked simple product. */
    private function mentionedPrice(string $html, string $currency): ?float
    {
        if (!preg_match('/^[A-Z]{3}$/D', $currency)) {
            return null;
        }
        $symbol = ['KRW' => '₩', 'EUR' => '€', 'GBP' => '£'][$currency] ?? null;
        $prefix = $symbol ? '(?:\b' . $currency . '|' . $symbol . ')' : '\b' . $currency;
        $suffix = $currency === 'KRW' ? '(?:KRW\b|원)' : $currency . '\b';
        $number = '(?:[0-9]{1,3}(?:,[0-9]{3})+|[0-9]+)(?:\.[0-9]{1,2})?';
        $regex = '/' . $prefix . '\h*(' . $number . ')(?![0-9]|[,.][0-9])'
            . '|(?<![0-9.,])(' . $number . ')\h*' . $suffix . '/iu';
        $text = ArticleText::visibleContent($html);
        if (preg_match_all($regex, $text, $matches, PREG_SET_ORDER) !== 1) {
            return null;
        }
        return (float) str_replace(',', '', $matches[0][1] !== '' ? $matches[0][1] : $matches[0][2]);
    }
}
