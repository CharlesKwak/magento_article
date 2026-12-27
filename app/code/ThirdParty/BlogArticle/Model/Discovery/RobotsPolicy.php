<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Discovery;

final class RobotsPolicy
{
    public static function allowsIndexing(?string $robots): bool
    {
        return !preg_match('/(?:^|[,;\s])(?:noindex|none)(?=$|[,;\s])/i', (string) $robots);
    }

    public static function allowsDiscovery(?string $robots): bool
    {
        return self::allowsIndexing($robots)
            && !preg_match('/(?:^|[,;\s])(?:nosnippet|max-snippet\s*:\s*0+)(?=$|[,;\s])/i', (string) $robots);
    }

    /** Page metadata replaces Magento's store default, so retain the stricter directive in each pair. */
    public static function forPage(string $defaults, string $page): string
    {
        $robots = strtoupper($defaults . ',' . $page);
        $robots = preg_replace('/\s*:\s*/', ':', $robots);
        $tokens = preg_split('/[,;\s]+/', $robots, -1, PREG_SPLIT_NO_EMPTY);
        $options = [];
        $snippetLimit = null;
        foreach ($tokens as $token) {
            if (preg_match('/^MAX-SNIPPET:(\d+)$/D', $token, $match)) {
                $snippetLimit = min($snippetLimit ?? PHP_INT_MAX, (int) $match[1]);
            } elseif (!in_array($token, ['INDEX', 'FOLLOW', 'ALL', 'NONE', 'NOINDEX', 'NOFOLLOW', 'MAX-SNIPPET:-1'], true)) {
                $options[$token] = true;
            }
        }
        $directives = [
            self::allowsIndexing($robots) ? 'INDEX' : 'NOINDEX',
            in_array('NONE', $tokens, true) || in_array('NOFOLLOW', $tokens, true) ? 'NOFOLLOW' : 'FOLLOW',
        ];
        if ($snippetLimit !== null && !isset($options['NOSNIPPET'])) {
            $options['MAX-SNIPPET:' . $snippetLimit] = true;
        }
        return implode(',', array_merge($directives, array_keys($options)));
    }
}
