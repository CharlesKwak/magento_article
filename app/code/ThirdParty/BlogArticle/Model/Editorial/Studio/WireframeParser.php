<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial\Studio;

/**
 * Parses existing storefront/WYSIWYG post HTML into Studio sitemap nodes and wireframe blocks.
 */
final class WireframeParser
{
    private const IGNORED_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed', 'svg', 'math',
        'noscript', 'template', 'textarea', 'form', 'title', 'head', 'meta', 'link',
    ];

    private const CONTAINER_TAGS = ['div', 'section', 'article', 'main', 'header', 'footer', 'aside'];

    /**
     * @return array{
     *     sitemap: array{nodes: list<array{id: string, title: string, level: int, block_id: string, goal: string}>},
     *     wireframe: array{blocks: list<array<string, mixed>>}
     * }
     */
    public function parseHtml(string $html, string $title = ''): array
    {
        $nodes = [];
        $blocks = [];

        $trimmed = trim($html);
        if ($trimmed === '') {
            return [
                'sitemap' => ['nodes' => $nodes],
                'wireframe' => ['blocks' => $blocks],
            ];
        }

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $loaded = $dom->loadHTML(
            '<html><head><meta charset="utf-8"></head><body>' . $trimmed . '</body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        );
        $body = $loaded ? $dom->getElementsByTagName('body')->item(0) : null;
        if (!$body instanceof \DOMElement) {
            return [
                'sitemap' => ['nodes' => $nodes],
                'wireframe' => ['blocks' => $blocks],
            ];
        }

        $state = [
            'blocks' => [],
            'nodes' => [],
            'currentIndex' => null,
            'hasHeading' => false,
            'hasProductSlot' => false,
            'blockSeq' => 0,
            'nodeSeq' => 0,
        ];

        $this->walkChildren($body, $state);

        return [
            'sitemap' => ['nodes' => $state['nodes']],
            'wireframe' => ['blocks' => $state['blocks']],
        ];
    }

    /**
     * @param array<string, mixed> $state
     */
    private function walkChildren(\DOMNode $parent, array &$state): void
    {
        foreach ($parent->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $text = $this->normalizeText($child->nodeValue ?? '');
                if ($text !== '') {
                    $this->appendParagraph($text, $state);
                }
                continue;
            }
            if (!$child instanceof \DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);
            if (in_array($tag, self::IGNORED_TAGS, true) || $child->hasAttribute('hidden')) {
                continue;
            }

            if (in_array($tag, self::CONTAINER_TAGS, true)) {
                $this->walkChildren($child, $state);
                continue;
            }

            if (in_array($tag, ['h2', 'h3', 'h4'], true)) {
                $headingText = $this->normalizeText($this->visibleText($child));
                if ($headingText === '') {
                    continue;
                }
                $level = (int) substr($tag, 1);
                $state['hasHeading'] = true;
                $blockId = $this->nextBlockId($state);
                $state['blocks'][] = [
                    'id' => $blockId,
                    'type' => 'rich_section',
                    'heading' => $headingText,
                    'heading_level' => $level,
                    'paragraphs' => [],
                ];
                $state['currentIndex'] = count($state['blocks']) - 1;

                ++$state['nodeSeq'];
                $state['nodes'][] = [
                    'id' => 'node-' . $state['nodeSeq'],
                    'title' => $headingText,
                    'level' => $level,
                    'block_id' => $blockId,
                    'goal' => '',
                ];
                continue;
            }

            if ($tag === 'p') {
                $text = $this->normalizeText($this->visibleText($child));
                if ($text === '') {
                    $img = $this->extractImageFromElement($child);
                    if ($img !== null) {
                        $this->attachImage($img, $state);
                    }
                    continue;
                }
                if (strtolower($text) === '[blog-products]') {
                    if (!$state['hasProductSlot']) {
                        $state['hasProductSlot'] = true;
                        $state['blocks'][] = [
                            'id' => $this->nextBlockId($state),
                            'type' => 'product_cards_slot',
                        ];
                        $state['currentIndex'] = null;
                    }
                    continue;
                }
                $this->appendParagraph($text, $state);
                continue;
            }

            if ($tag === 'ul' || $tag === 'ol') {
                $this->handleList($child, $state);
                continue;
            }

            if ($tag === 'blockquote') {
                $quote = $this->normalizeText($this->visibleText($child));
                if ($quote !== '') {
                    $idx = $this->ensureSectionBlock($state);
                    $existing = (string) ($state['blocks'][$idx]['quote'] ?? '');
                    $state['blocks'][$idx]['quote'] = $existing !== '' ? $existing . "\n" . $quote : $quote;
                }
                continue;
            }

            if ($tag === 'figure' || $tag === 'img') {
                $img = $this->extractImageFromElement($child);
                if ($img !== null) {
                    $this->attachImage($img, $state);
                }
                continue;
            }
        }
    }

    /**
     * @param array<string, mixed> $state
     */
    private function appendParagraph(string $text, array &$state): void
    {
        if (strtolower($text) === '[blog-products]') {
            if (!$state['hasProductSlot']) {
                $state['hasProductSlot'] = true;
                $state['blocks'][] = [
                    'id' => $this->nextBlockId($state),
                    'type' => 'product_cards_slot',
                ];
                $state['currentIndex'] = null;
            }
            return;
        }
        $idx = $this->ensureSectionBlock($state);
        if (!isset($state['blocks'][$idx]['paragraphs']) || !is_array($state['blocks'][$idx]['paragraphs'])) {
            $state['blocks'][$idx]['paragraphs'] = [];
        }
        $state['blocks'][$idx]['paragraphs'][] = $text;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function handleList(\DOMElement $list, array &$state): void
    {
        $items = [];
        $links = [];
        $allLinks = true;

        foreach ($list->childNodes as $li) {
            if (!$li instanceof \DOMElement || strtolower($li->tagName) !== 'li') {
                continue;
            }
            $text = $this->normalizeText($this->visibleText($li));
            if ($text === '') {
                continue;
            }
            $items[] = $text;

            $anchors = $li->getElementsByTagName('a');
            if ($anchors->length === 1) {
                $anchor = $anchors->item(0);
                if ($anchor instanceof \DOMElement) {
                    $safeHref = WireframeCompiler::sanitizeHref($anchor->getAttribute('href'));
                    $label = $this->normalizeText($this->visibleText($anchor));
                    if ($safeHref !== null && $label !== '') {
                        $rest = trim(preg_replace('/^[\s—–:-]+/u', '', trim(str_replace($label, '', $text))) ?? '');
                        $links[] = ['label' => $label, 'href' => $safeHref, 'reason' => $rest];
                        continue;
                    }
                }
            }
            $allLinks = false;
        }

        if ($items === []) {
            return;
        }

        $idx = $this->ensureSectionBlock($state);
        if ($allLinks && $links !== []) {
            $existingLinks = is_array($state['blocks'][$idx]['links'] ?? null) ? $state['blocks'][$idx]['links'] : [];
            $state['blocks'][$idx]['links'] = array_merge($existingLinks, $links);
            return;
        }

        $existingItems = is_array($state['blocks'][$idx]['items'] ?? null) ? $state['blocks'][$idx]['items'] : [];
        $state['blocks'][$idx]['items'] = array_merge($existingItems, $items);
    }

    /**
     * @param array<string, string> $img
     * @param array<string, mixed> $state
     */
    private function attachImage(array $img, array &$state): void
    {
        $idx = $this->ensureSectionBlock($state);
        if (!isset($state['blocks'][$idx]['image'])) {
            $state['blocks'][$idx]['image'] = $img;
        }
    }

    /**
     * @param array<string, mixed> $state
     */
    private function ensureSectionBlock(array &$state): int
    {
        if ($state['currentIndex'] !== null && isset($state['blocks'][$state['currentIndex']])) {
            return (int) $state['currentIndex'];
        }
        $type = $state['hasHeading'] ? 'rich_section' : 'hero_lead';
        $state['blocks'][] = [
            'id' => $this->nextBlockId($state),
            'type' => $type,
            'paragraphs' => [],
        ];
        $state['currentIndex'] = count($state['blocks']) - 1;
        return (int) $state['currentIndex'];
    }

    /**
     * @param array<string, mixed> $state
     */
    private function nextBlockId(array &$state): string
    {
        ++$state['blockSeq'];
        return 'blk-' . $state['blockSeq'];
    }

    /**
     * @return array{src: string, alt: string, caption: string}|null
     */
    private function extractImageFromElement(\DOMElement $element): ?array
    {
        $tag = strtolower($element->tagName);
        $img = $tag === 'img' ? $element : $element->getElementsByTagName('img')->item(0);
        if (!$img instanceof \DOMElement) {
            return null;
        }
        $src = WireframeCompiler::sanitizeImageSrc($img->getAttribute('src'));
        if ($src === null) {
            return null;
        }
        $caption = '';
        if ($tag === 'figure') {
            $capNode = $element->getElementsByTagName('figcaption')->item(0);
            if ($capNode instanceof \DOMElement) {
                $caption = $this->normalizeText($this->visibleText($capNode));
            }
        }
        return [
            'src' => $src,
            'alt' => $this->normalizeText($img->getAttribute('alt')),
            'caption' => $caption,
        ];
    }

    private function visibleText(\DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $out .= $child->nodeValue ?? '';
                continue;
            }
            if (!$child instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, self::IGNORED_TAGS, true) || $child->hasAttribute('hidden')) {
                continue;
            }
            if ($tag === 'br') {
                $out .= ' ';
                continue;
            }
            $out .= $this->visibleText($child);
        }
        return $out;
    }

    private function normalizeText(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }
}
