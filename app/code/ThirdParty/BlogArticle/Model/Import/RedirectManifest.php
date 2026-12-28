<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Import;

use ThirdParty\BlogArticle\Model\UrlKeyGenerator;

/** Only local, unambiguous paths can enter a 301 manifest. Paths omit the store base. */
class RedirectManifest
{
    public const HEADER = ['request_path', 'target_path', 'redirect_type', 'store_id'];

    public static function sourcePath(string $source): string
    {
        if (preg_match('~^https?://~i', $source)) {
            $url = parse_url($source);
            if (!$url || empty($url['host']) || isset($url['user']) || isset($url['query']) || isset($url['fragment'])) {
                throw new \InvalidArgumentException('Use a source URL without credentials, query or fragment.');
            }
            $source = $url['path'] ?? '';
        }
        if (str_starts_with($source, '/')) {
            $source = substr($source, 1);
        }
        if (strlen($source) > 255 || !preg_match('~^[a-zA-Z0-9_][a-zA-Z0-9_./-]*$~D', $source)
            || str_contains($source, '..') || str_contains($source, '//') || str_contains($source, '/.')
        ) {
            throw new \InvalidArgumentException('Invalid legacy path. Use a plain, store-relative path.');
        }
        return $source;
    }

    /** Returns a CSV record or an empty list for the current canonical path. */
    public static function record(string $source, string $key, int $storeId): array
    {
        $source = self::sourcePath($source);
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $key)
            || in_array($key, UrlKeyGenerator::RESERVED, true) || strlen($key) > 250
        ) {
            throw new \InvalidArgumentException('Invalid /blog/ redirect target.');
        }
        $target = 'blog/' . $key;
        return rtrim($source, '/') === $target ? [] : [$source, $target, '301', (string) $storeId];
    }

    public static function write(string $path, array $records): void
    {
        if (!stream_is_local($path) || !str_ends_with(strtolower($path), '.csv') || str_contains($path, '://')) {
            throw new \InvalidArgumentException('Choose a local .csv file for the redirect map.');
        }
        $message = 'Cannot create the redirect map. Choose a new, writable CSV path.';
        try {
            // Exclusive creation still prevents overwrites if another process wins the race.
            $handle = file_exists($path) ? false : fopen($path, 'xb');
        } catch (\Exception $error) {
            throw new \RuntimeException($message, 0, $error);
        }
        if (!$handle) {
            throw new \RuntimeException($message);
        }
        try {
            foreach ([self::HEADER, ...$records] as $row) {
                if (fputcsv($handle, $row, ',', '"', '') === false) {
                    throw new \RuntimeException('Writing the redirect map failed.');
                }
            }
        } finally {
            fclose($handle);
        }
    }
}
