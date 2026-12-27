<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Discovery;

final class ArticleText
{
    /** Single-line labels and excerpts. No CMS template processor or shortcodes are executed. */
    public static function plainText(string $html, int $limit = 280): string
    {
        return self::oneLine(self::visibleContent($html), $limit);
    }

    public static function oneLine(string $text, int $limit): string
    {
        $text = preg_replace('/\s+/u', ' ', $text) ?? '';
        return mb_substr(trim($text), 0, max(0, $limit), 'UTF-8');
    }

    public static function visibleContent(string $html): string
    {
        $text = str_contains($html, '<')
            ? self::htmlText($html)
            : html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Preserve operators, variable_names and code indentation while dropping embedded directives.
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $replacements = [
            '/(?!\n|\t)[\p{Cc}\p{Cf}]/u' => '',
            '~<(script|style|template)\b[^>]*>.*?(?:</\1\s*>|$)~is' => '',
            '/\{\{.*?(?:\}\}|$)/s' => '',
            '/!?\[([^\]\n]*)\]\([^)\n]*\)/' => '$1',
            '/(?<![\w$])\[\/?[a-z][\w-]*(?:[ \t]+[^\]\n]*)?\/?\]/i' => '',
            '/^\h*#{1,6}\h+/m' => '',
            '/(?<!\w)\*\*(\S(?:[^\n]*?\S)?)\*\*(?!\w)/' => '$1',
            '/[ \t]+\n/' => "\n",
            '/\n{3,}/' => "\n\n",
        ];
        foreach ($replacements as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? '';
        }
        return trim($text);
    }

    private static function htmlText(string $html): string
    {
        $dom = new \DOMDocument();
        $loaded = $dom->loadHTML(
            '<html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        );
        if (!$loaded) {
            return '';
        }
        $xpath = new \DOMXPath($dom);
        $hidden = '//script|//style|//template|//noscript|//iframe|//object|//svg|//title|//textarea'
            . '|//*[@hidden or @data-nosnippet or translate(@aria-hidden, "TRUE", "true")="true"]';
        foreach ($xpath->query($hidden) as $node) {
            $node->parentNode?->removeChild($node);
        }
        foreach ($xpath->query('//*[@style]') as $node) {
            if (preg_match('/(?:display\s*:\s*none|visibility\s*:\s*(hidden|collapse))/i', $node->getAttribute('style'))) {
                $node->parentNode?->removeChild($node);
            }
        }
        // Collapse HTML source indentation before adding the visible block boundaries.
        foreach ($xpath->query('//body//text()[not(ancestor::pre)]') as $node) {
            $node->nodeValue = preg_replace('/[ \t\r\n]+/', ' ', $node->nodeValue);
        }
        $blocks = '//p|//div|//article|//section|//blockquote|//pre|//h1|//h2|//h3|//h4|//h5|//h6|//li|//tr|//br';
        foreach ($xpath->query($blocks) as $node) {
            $node->parentNode->insertBefore($dom->createTextNode("\n"), $node);
            if ($node->nodeName !== 'br') {
                $node->parentNode->insertBefore($dom->createTextNode("\n"), $node->nextSibling);
            }
        }
        return $dom->getElementsByTagName('body')->item(0)?->textContent ?? '';
    }
}
