<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial\Studio;

/**
 * Deterministic compiler from structured Studio wireframe JSON to strict allow-list storefront HTML.
 *
 * Emits ONLY: h2, h3, h4, p, ul, li, blockquote, strong, em, a (safe href), figure, figcaption, img (safe src),
 * and at most one <p>[blog-products]</p> placeholder. Zero raw HTML passthrough.
 */
final class WireframeCompiler
{
    public const BLOCK_TYPES = [
        'hero_lead',
        'buying_criteria',
        'product_spotlight',
        'product_cards_slot',
        'scenario_matrix',
        'care_and_faq',
        'internal_links',
        'rich_section',
    ];

    private const MAX_BLOCKS = 50;
    private const MAX_ITEMS = 40;

    /**
     * Compile wireframe structure (`['blocks' => [...]]` or direct block list) into safe HTML.
     *
     * @param array<mixed> $wireframe
     */
    public function compile(array $wireframe): string
    {
        $blocks = isset($wireframe['blocks']) && is_array($wireframe['blocks'])
            ? $wireframe['blocks']
            : (array_is_list($wireframe) ? $wireframe : []);

        $fragments = [];
        $emittedProductSlot = false;
        $count = 0;

        foreach ($blocks as $block) {
            if (!is_array($block)) {
                continue;
            }
            if (++$count > self::MAX_BLOCKS) {
                break;
            }

            $type = is_string($block['type'] ?? null) ? strtolower(trim($block['type'])) : 'rich_section';
            if (!in_array($type, self::BLOCK_TYPES, true)) {
                $type = 'rich_section';
            }

            if ($type === 'product_cards_slot') {
                if ($emittedProductSlot) {
                    continue;
                }
                $emittedProductSlot = true;
                $slotParts = [];
                $heading = $this->renderHeading($block, 2);
                if ($heading !== '') {
                    $slotParts[] = $heading;
                }
                $slotParts[] = '<p>[blog-products]</p>';
                $fragments[] = implode("\n", $slotParts);
                continue;
            }

            $rendered = match ($type) {
                'hero_lead' => $this->compileHeroLead($block),
                'buying_criteria' => $this->compileBuyingCriteria($block),
                'product_spotlight' => $this->compileProductSpotlight($block),
                'scenario_matrix' => $this->compileScenarioMatrix($block),
                'care_and_faq' => $this->compileCareAndFaq($block),
                'internal_links' => $this->compileInternalLinks($block),
                default => $this->compileRichSection($block),
            };

            if ($rendered !== '') {
                $fragments[] = $rendered;
            }
        }

        return trim(implode("\n\n", $fragments));
    }

    /**
     * Normalize untrusted wireframe input into bounded, schema-valid blocks (max 1 product_cards_slot).
     *
     * @param array<mixed> $wireframe
     * @return array{blocks: list<array<string, mixed>>}
     */
    public static function normalizeWireframe(array $wireframe): array
    {
        $rawBlocks = isset($wireframe['blocks']) && is_array($wireframe['blocks'])
            ? $wireframe['blocks']
            : (array_is_list($wireframe) ? $wireframe : []);

        $blocks = [];
        $hasSlot = false;
        $idx = 0;

        foreach ($rawBlocks as $block) {
            if (!is_array($block) || count($blocks) >= self::MAX_BLOCKS) {
                continue;
            }
            $type = is_string($block['type'] ?? null) ? strtolower(trim($block['type'])) : 'rich_section';
            if (!in_array($type, self::BLOCK_TYPES, true)) {
                $type = 'rich_section';
            }
            if ($type === 'product_cards_slot') {
                if ($hasSlot) {
                    continue;
                }
                $hasSlot = true;
            }

            ++$idx;
            $id = is_string($block['id'] ?? null) && preg_match('/^[a-zA-Z0-9_-]{1,48}$/D', trim($block['id']))
                ? trim($block['id'])
                : 'blk-' . $idx;

            $clean = ['id' => $id, 'type' => $type];
            if (is_string($block['heading'] ?? null) && trim($block['heading']) !== '') {
                $clean['heading'] = mb_substr(trim($block['heading']), 0, 240, 'UTF-8');
            }
            if (isset($block['heading_level']) && is_numeric($block['heading_level'])) {
                $clean['heading_level'] = max(2, min(4, (int) $block['heading_level']));
            }
            foreach (['lead', 'body', 'quote', 'callout', 'sku', 'product_name', 'best_for', 'caveat'] as $strKey) {
                if (is_string($block[$strKey] ?? null) && trim($block[$strKey]) !== '') {
                    $clean[$strKey] = mb_substr(trim($block[$strKey]), 0, 4000, 'UTF-8');
                }
            }
            foreach (['paragraphs', 'items', 'bullets', 'criteria', 'pros', 'cons', 'scenarios', 'faqs', 'links'] as $listKey) {
                if (is_array($block[$listKey] ?? null)) {
                    $clean[$listKey] = array_slice(array_values($block[$listKey]), 0, self::MAX_ITEMS);
                }
            }
            if (is_array($block['image'] ?? null)) {
                $src = is_string($block['image']['src'] ?? null) ? self::sanitizeImageSrc($block['image']['src']) : null;
                if ($src !== null) {
                    $clean['image'] = [
                        'src' => $src,
                        'alt' => is_string($block['image']['alt'] ?? null)
                            ? mb_substr(trim($block['image']['alt']), 0, 240, 'UTF-8')
                            : '',
                        'caption' => is_string($block['image']['caption'] ?? null)
                            ? mb_substr(trim($block['image']['caption']), 0, 400, 'UTF-8')
                            : '',
                    ];
                }
            }
            $blocks[] = $clean;
        }

        return ['blocks' => $blocks];
    }

    public static function sanitizeHref(string $href): ?string
    {
        $href = trim($href);
        if ($href === '' || strlen($href) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $href)) {
            return null;
        }
        if (str_starts_with($href, '//')) {
            return null;
        }
        if (html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8') !== $href) {
            return null;
        }
        if (preg_match('~^https?://~i', $href)) {
            if (filter_var($href, FILTER_VALIDATE_URL) === false || parse_url($href, PHP_URL_USER) !== null) {
                return null;
            }
            return $href;
        }
        if (str_contains($href, ':')) {
            return null;
        }
        return $href;
    }

    public static function sanitizeImageSrc(string $src): ?string
    {
        $src = trim($src);
        if ($src === '' || strlen($src) > 2048 || preg_match('/[\x00-\x1f\x7f\\\\]/', $src) || str_starts_with($src, '//')) {
            return null;
        }
        if (preg_match('~^https?://~i', $src)) {
            if (filter_var($src, FILTER_VALIDATE_URL) === false || parse_url($src, PHP_URL_USER) !== null) {
                return null;
            }
            $path = ltrim((string) parse_url($src, PHP_URL_PATH), '/');
        } else {
            $path = preg_replace('~^/?media/~', '', $src) ?? '';
            if (!preg_match('~^(?:blogarticle|wysiwyg|catalog/product)/~', $path)) {
                return null;
            }
        }

        if (preg_match('/%(?:2f|5c)/i', $path)
            || str_contains($path, '..')
            || !preg_match('~^(?:[\pL\pN_-][\pL\pN_. -]*/)*[\pL\pN_-][\pL\pN_. -]*\.(?:jpe?g|png|gif|webp|avif)$~iuD', rawurldecode($path))
        ) {
            return null;
        }
        return $src;
    }

    /**
     * @param array<string, mixed> $block
     */
    private function compileHeroLead(array $block): string
    {
        $parts = [];
        $heading = $this->renderHeading($block, 2);
        if ($heading !== '') {
            $parts[] = $heading;
        }
        $lead = $this->cleanText($block['lead'] ?? null);
        if ($lead !== '' && !$this->isProductSlotToken($lead)) {
            $parts[] = '<p><strong>' . $this->esc($lead) . '</strong></p>';
        }
        foreach ($this->extractParagraphs($block) as $p) {
            $parts[] = '<p>' . $this->esc($p) . '</p>';
        }
        $quote = $this->renderQuote($block);
        if ($quote !== '') {
            $parts[] = $quote;
        }
        $figure = $this->renderImage($block['image'] ?? null);
        if ($figure !== '') {
            $parts[] = $figure;
        }
        return implode("\n", $parts);
    }

    /**
     * @param array<string, mixed> $block
     */
    private function compileBuyingCriteria(array $block): string
    {
        $parts = [];
        $heading = $this->renderHeading($block, 2);
        if ($heading !== '') {
            $parts[] = $heading;
        }
        foreach ($this->extractParagraphs($block) as $p) {
            $parts[] = '<p>' . $this->esc($p) . '</p>';
        }
        $items = $block['criteria'] ?? $block['items'] ?? $block['bullets'] ?? [];
        $list = $this->renderList(is_array($items) ? $items : []);
        if ($list !== '') {
            $parts[] = $list;
        }
        return implode("\n", $parts);
    }

    /**
     * @param array<string, mixed> $block
     */
    private function compileProductSpotlight(array $block): string
    {
        $parts = [];
        $headingText = $this->cleanText($block['heading'] ?? null);
        if ($headingText === '') {
            $headingText = $this->cleanText($block['product_name'] ?? null);
        }
        if ($headingText !== '') {
            $level = $this->headingLevel($block, 3);
            $parts[] = sprintf('<h%d>%s</h%d>', $level, $this->esc($headingText), $level);
        }

        $sku = $this->cleanText($block['sku'] ?? null);
        if ($sku !== '') {
            $parts[] = '<p><strong>SKU:</strong> <em>' . $this->esc($sku) . '</em></p>';
        }

        $bestFor = $this->cleanText($block['best_for'] ?? null);
        if ($bestFor !== '') {
            $parts[] = '<p><strong>Best for:</strong> ' . $this->esc($bestFor) . '</p>';
        }

        foreach ($this->extractParagraphs($block) as $p) {
            $parts[] = '<p>' . $this->esc($p) . '</p>';
        }

        $listItems = [];
        foreach (['items', 'bullets', 'pros', 'cons'] as $key) {
            if (!is_array($block[$key] ?? null)) {
                continue;
            }
            foreach ($block[$key] as $entry) {
                if (is_string($entry) && trim($entry) !== '') {
                    $prefix = match ($key) {
                        'pros' => ['label' => 'Pro', 'text' => trim($entry)],
                        'cons' => ['label' => 'Trade-off', 'text' => trim($entry)],
                        default => trim($entry),
                    };
                    $listItems[] = $prefix;
                } elseif (is_array($entry)) {
                    $listItems[] = $entry;
                }
            }
        }
        $list = $this->renderList($listItems);
        if ($list !== '') {
            $parts[] = $list;
        }

        $caveat = $this->cleanText($block['caveat'] ?? null);
        if ($caveat !== '') {
            $parts[] = '<blockquote><p><em>' . $this->esc($caveat) . '</em></p></blockquote>';
        }

        $quote = $this->renderQuote($block);
        if ($quote !== '') {
            $parts[] = $quote;
        }

        $figure = $this->renderImage($block['image'] ?? null);
        if ($figure !== '') {
            $parts[] = $figure;
        }
        return implode("\n", $parts);
    }

    /**
     * @param array<string, mixed> $block
     */
    private function compileScenarioMatrix(array $block): string
    {
        $parts = [];
        $heading = $this->renderHeading($block, 2);
        if ($heading !== '') {
            $parts[] = $heading;
        }
        foreach ($this->extractParagraphs($block) as $p) {
            $parts[] = '<p>' . $this->esc($p) . '</p>';
        }

        $rows = $block['scenarios'] ?? $block['items'] ?? [];
        if (is_array($rows)) {
            $lis = [];
            foreach (array_slice($rows, 0, self::MAX_ITEMS) as $row) {
                if (is_string($row)) {
                    $text = trim($row);
                    if ($text !== '' && !$this->isProductSlotToken($text)) {
                        $lis[] = '<li>' . $this->esc($text) . '</li>';
                    }
                    continue;
                }
                if (!is_array($row)) {
                    continue;
                }
                $scenario = $this->cleanText($row['scenario'] ?? $row['who'] ?? $row['label'] ?? null);
                $rec = $this->cleanText($row['recommendation'] ?? $row['choice'] ?? $row['text'] ?? null);
                $note = $this->cleanText($row['note'] ?? $row['reason'] ?? null);
                $segments = [];
                if ($scenario !== '') {
                    $segments[] = '<strong>' . $this->esc($scenario) . '</strong>';
                }
                if ($rec !== '') {
                    $segments[] = $this->esc($rec);
                }
                if ($note !== '') {
                    $segments[] = '<em>' . $this->esc($note) . '</em>';
                }
                if ($segments !== []) {
                    $lis[] = '<li>' . implode(' — ', $segments) . '</li>';
                }
            }
            if ($lis !== []) {
                $parts[] = "<ul>\n" . implode("\n", $lis) . "\n</ul>";
            }
        }

        return implode("\n", $parts);
    }

    /**
     * @param array<string, mixed> $block
     */
    private function compileCareAndFaq(array $block): string
    {
        $parts = [];
        $heading = $this->renderHeading($block, 2);
        if ($heading !== '') {
            $parts[] = $heading;
        }
        foreach ($this->extractParagraphs($block) as $p) {
            $parts[] = '<p>' . $this->esc($p) . '</p>';
        }

        $faqs = $block['faqs'] ?? $block['items'] ?? [];
        if (is_array($faqs)) {
            $plainItems = [];
            foreach (array_slice($faqs, 0, self::MAX_ITEMS) as $faq) {
                if (is_array($faq)) {
                    $q = $this->cleanText($faq['question'] ?? $faq['q'] ?? null);
                    $a = $this->cleanText($faq['answer'] ?? $faq['a'] ?? null);
                    if ($q !== '' && $a !== '') {
                        $parts[] = '<h3>' . $this->esc($q) . '</h3>';
                        $parts[] = '<p>' . $this->esc($a) . '</p>';
                    } else {
                        $plainItems[] = $faq;
                    }
                } elseif (is_string($faq) && trim($faq) !== '') {
                    $plainItems[] = $faq;
                }
            }
            if ($plainItems !== []) {
                $list = $this->renderList($plainItems);
                if ($list !== '') {
                    $parts[] = $list;
                }
            }
        }

        return implode("\n", $parts);
    }

    /**
     * @param array<string, mixed> $block
     */
    private function compileInternalLinks(array $block): string
    {
        $parts = [];
        $heading = $this->renderHeading($block, 2);
        if ($heading !== '') {
            $parts[] = $heading;
        }
        foreach ($this->extractParagraphs($block) as $p) {
            $parts[] = '<p>' . $this->esc($p) . '</p>';
        }

        $links = $block['links'] ?? $block['items'] ?? [];
        if (is_array($links)) {
            $lis = [];
            foreach (array_slice($links, 0, self::MAX_ITEMS) as $link) {
                if (!is_array($link)) {
                    if (is_string($link) && trim($link) !== '' && !$this->isProductSlotToken($link)) {
                        $lis[] = '<li>' . $this->esc(trim($link)) . '</li>';
                    }
                    continue;
                }
                $label = $this->cleanText($link['label'] ?? $link['anchor'] ?? $link['text'] ?? $link['title'] ?? null);
                $reason = $this->cleanText($link['reason'] ?? $link['note'] ?? null);
                $rawHref = $this->cleanText($link['href'] ?? $link['url'] ?? null);
                if ($rawHref === '') {
                    $urlKey = $this->cleanText($link['url_key'] ?? null);
                    if ($urlKey !== '' && preg_match('/^[\p{L}\p{N}][\p{L}\p{N}._-]*$/uD', $urlKey)) {
                        $rawHref = '/blog/' . rawurlencode($urlKey);
                    }
                }
                $safeHref = $rawHref !== '' ? self::sanitizeHref($rawHref) : null;
                if ($label === '' && $safeHref !== null) {
                    $label = $safeHref;
                }
                if ($label === '') {
                    continue;
                }
                $anchor = $safeHref !== null
                    ? '<a href="' . $this->esc($safeHref) . '">' . $this->esc($label) . '</a>'
                    : $this->esc($label);
                $lis[] = '<li>' . $anchor . ($reason !== '' ? ' — ' . $this->esc($reason) : '') . '</li>';
            }
            if ($lis !== []) {
                $parts[] = "<ul>\n" . implode("\n", $lis) . "\n</ul>";
            }
        }

        return implode("\n", $parts);
    }

    /**
     * @param array<string, mixed> $block
     */
    private function compileRichSection(array $block): string
    {
        $parts = [];
        $heading = $this->renderHeading($block, 2);
        if ($heading !== '') {
            $parts[] = $heading;
        }
        foreach ($this->extractParagraphs($block) as $p) {
            $parts[] = '<p>' . $this->esc($p) . '</p>';
        }
        $items = $block['items'] ?? $block['bullets'] ?? [];
        if (is_array($items) && $items !== []) {
            $list = $this->renderList($items);
            if ($list !== '') {
                $parts[] = $list;
            }
        }
        if (is_array($block['links'] ?? null) && $block['links'] !== []) {
            $linkHtml = $this->compileInternalLinks(['links' => $block['links']]);
            if ($linkHtml !== '') {
                $parts[] = $linkHtml;
            }
        }
        $quote = $this->renderQuote($block);
        if ($quote !== '') {
            $parts[] = $quote;
        }
        $figure = $this->renderImage($block['image'] ?? null);
        if ($figure !== '') {
            $parts[] = $figure;
        }
        return implode("\n", $parts);
    }

    /**
     * @param array<string, mixed> $block
     */
    private function renderHeading(array $block, int $defaultLevel): string
    {
        $text = $this->cleanText($block['heading'] ?? null);
        if ($text === '') {
            return '';
        }
        $level = $this->headingLevel($block, $defaultLevel);
        return sprintf('<h%d>%s</h%d>', $level, $this->esc($text), $level);
    }

    /**
     * @param array<string, mixed> $block
     */
    private function headingLevel(array $block, int $defaultLevel): int
    {
        $raw = $block['heading_level'] ?? $defaultLevel;
        return is_numeric($raw) ? max(2, min(4, (int) $raw)) : max(2, min(4, $defaultLevel));
    }

    /**
     * @param array<string, mixed> $block
     * @return list<string>
     */
    private function extractParagraphs(array $block): array
    {
        $paragraphs = [];
        if (is_string($block['body'] ?? null)) {
            $chunks = preg_split('/\R{2,}/', trim($block['body'])) ?: [];
            foreach ($chunks as $chunk) {
                $line = trim($chunk);
                if ($line !== '' && !$this->isProductSlotToken($line)) {
                    $paragraphs[] = $line;
                }
            }
        }
        if (is_array($block['paragraphs'] ?? null)) {
            foreach (array_slice($block['paragraphs'], 0, self::MAX_ITEMS) as $entry) {
                if (is_string($entry)) {
                    $line = trim($entry);
                    if ($line !== '' && !$this->isProductSlotToken($line)) {
                        $paragraphs[] = $line;
                    }
                }
            }
        }
        return $paragraphs;
    }

    /**
     * @param array<mixed> $items
     */
    private function renderList(array $items): string
    {
        $lis = [];
        foreach (array_slice($items, 0, self::MAX_ITEMS) as $item) {
            if (is_string($item)) {
                $text = trim($item);
                if ($text !== '' && !$this->isProductSlotToken($text)) {
                    $lis[] = '<li>' . $this->esc($text) . '</li>';
                }
                continue;
            }
            if (!is_array($item)) {
                continue;
            }
            $label = $this->cleanText($item['label'] ?? $item['title'] ?? null);
            $detail = $this->cleanText($item['detail'] ?? $item['text'] ?? $item['description'] ?? null);
            if ($label !== '' && $detail !== '') {
                $lis[] = '<li><strong>' . $this->esc($label) . ':</strong> ' . $this->esc($detail) . '</li>';
            } elseif ($label !== '') {
                $lis[] = '<li><strong>' . $this->esc($label) . '</strong></li>';
            } elseif ($detail !== '') {
                $lis[] = '<li>' . $this->esc($detail) . '</li>';
            }
        }
        return $lis !== [] ? "<ul>\n" . implode("\n", $lis) . "\n</ul>" : '';
    }

    /**
     * @param array<string, mixed> $block
     */
    private function renderQuote(array $block): string
    {
        $quote = $this->cleanText($block['quote'] ?? $block['blockquote'] ?? $block['callout'] ?? null);
        if ($quote === '' || $this->isProductSlotToken($quote)) {
            return '';
        }
        return '<blockquote><p>' . $this->esc($quote) . '</p></blockquote>';
    }

    private function renderImage(mixed $image): string
    {
        if (!is_array($image)) {
            return '';
        }
        $src = is_string($image['src'] ?? null) ? self::sanitizeImageSrc($image['src']) : null;
        if ($src === null) {
            return '';
        }
        $alt = $this->cleanText($image['alt'] ?? null);
        $caption = $this->cleanText($image['caption'] ?? $image['figcaption'] ?? null);
        $img = '<img src="' . $this->esc($src) . '" alt="' . $this->esc($alt) . '">';
        if ($caption !== '') {
            return '<figure>' . $img . '<figcaption>' . $this->esc($caption) . '</figcaption></figure>';
        }
        return '<figure>' . $img . '</figure>';
    }

    private function isProductSlotToken(string $text): bool
    {
        return strtolower(trim($text)) === '[blog-products]';
    }

    private function cleanText(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
