<?php
declare(strict_types=1);

/** Build either the manual installation kit or a Composer-installable module. */
final class ModulePackage
{
    private const ROOT = __DIR__ . '/..';
    private const MODULE = 'app/code/ThirdParty/BlogArticle/';

    // Component versions come from magento/magento2 tag 2.4.8 composer.json ("replace").
    // The repository alone stays installable without repo.magento.com credentials.
    private const RUNTIME = [
        'magento/module-authorization' => '^100.4.8',
        'magento/module-backend' => '^102.0.8',
        'magento/module-catalog' => '^104.0.8',
        'magento/module-catalog-inventory' => '^100.4.8',
        'magento/module-catalog-search' => '^102.0.8',
        'magento/module-checkout' => '^100.4.8',
        'magento/module-cms' => '^104.0.8',
        'magento/module-config' => '^101.2.8',
        'magento/module-cookie' => '^100.4.8',
        'magento/module-cron' => '^100.4.8',
        'magento/module-customer' => '^103.0.8',
        'magento/module-email' => '^101.1.8',
        'magento/module-graph-ql' => '^100.4.8',
        'magento/module-page-cache' => '^100.4.8',
        'magento/module-search' => '^101.1.8',
        'magento/module-sitemap' => '^100.4.7',
        'magento/module-store' => '^101.1.8',
        'magento/module-theme' => '^101.1.8',
        'magento/module-ui' => '^101.2.8',
        'magento/module-url-rewrite' => '^102.0.7',
        'magento/module-webapi' => '^100.4.7',
        'magento/module-widget' => '^101.2.8',
        'psr/log' => '^2 || ^3',
        'symfony/console' => '^6.4 || ^7.4',
    ];

    public static function build(string $directory, bool $moduleRoot, ?string $vendor = null): string
    {
        $composer = json_decode(self::read('composer.json'), true, 512, JSON_THROW_ON_ERROR);
        if ($vendor !== null && (!$moduleRoot || $vendor === '' || $vendor !== explode('/', $composer['name'])[0])) {
            throw new InvalidArgumentException('Use --module-root with the exact Marketplace Vendor Name matching composer.json.');
        }
        $version = $composer['version'];
        $module = simplexml_load_string(self::read(self::MODULE . 'etc/module.xml'))->module;
        if (!preg_match('/^\d+\.\d+\.\d+$/D', $version) || $version !== (string) $module['setup_version']
            || (string) $module['name'] !== 'ThirdParty_BlogArticle') {
            throw new RuntimeException('Invalid module identity or version.');
        }
        $files = self::files(self::MODULE, $moduleRoot ? '' : self::MODULE);
        $files['LICENSE'] = 'LICENSE';
        unset($composer['require-dev']);
        if ($moduleRoot) {
            $composer['require']['magento/framework'] = $composer['extra']['magento']['framework'];
            $composer['require'] += self::RUNTIME;
            unset($composer['suggest'], $composer['extra']);
            $composer['autoload'] = ['files' => ['registration.php'], 'psr-4' => ['ThirdParty\\BlogArticle\\' => '']];
        } else {
            $files += self::files('docs/', 'docs/') + ['README.md' => 'README.md', 'llms.txt' => 'llms.txt'];
        }
        $files['composer.json'] = null;
        ksort($files, SORT_STRING);
        $manifest = json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create output directory.');
        }
        $archive = $directory . '/thirdparty-blog-article-' . ($moduleRoot ? 'module-' : '') . $version . '.zip';
        $temp = tempnam($directory, 'archive-');
        if ($temp === false) {
            throw new RuntimeException('Cannot reserve a temporary archive.');
        }
        try {
            $zip = new ZipArchive();
            if ($zip->open($temp, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Cannot create ZIP.');
            }
            foreach ($files as $name => $path) {
                $bytes = $path === null ? $manifest : self::read($path);
                if (!str_contains($bytes, "\0")) {
                    $bytes = str_replace("\r\n", "\n", $bytes);
                }
                // Stable order, line endings, file modes and local DOS timestamps across checkouts.
                if (!$zip->addFromString($name, $bytes)
                    || !$zip->setMtimeName($name, mktime(0, 0, 0, 1, 1, 2000))
                    || !$zip->setExternalAttributesName($name, ZipArchive::OPSYS_UNIX, 0100644 << 16)) {
                    throw new RuntimeException("Cannot package $name.");
                }
            }
            if (!$zip->close() || ($moduleRoot && filesize($temp) > 30_000_000)
                || !chmod($temp, 0644) || !rename($temp, $archive)) {
                throw new RuntimeException('Could not finalize archive. Module-root ZIPs must fit within 30 MB.');
            }
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
        return $archive;
    }

    private static function read(string $path): string
    {
        $file = self::ROOT . '/' . $path;
        if (is_link($file) || !is_file($file) || ($bytes = file_get_contents($file)) === false) {
            throw new RuntimeException("Invalid package file: $path");
        }
        return $bytes;
    }

    private static function files(string $tree, string $prefix): array
    {
        $dir = self::ROOT . '/' . $tree;
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $name = str_replace('\\', '/', substr($file->getPathname(), strlen($dir)));
            if (preg_match('~(^|/)(\.|(?:tests?|dev|vendor|node_modules)/)~i', $name)) {
                continue;
            }
            if ($tree === self::MODULE && !preg_match('~\.(php|phtml|xml|graphqls|js|css|html|csv)$|^etc/db_schema_whitelist\.json$~D', $name)) {
                throw new RuntimeException("Unexpected module file: $name");
            }
            $files[$prefix . $name] = $tree . $name;
        }
        return $files;
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    try {
        $args = array_slice($argv, 1);
        $flat = ($args[0] ?? null) === '--module-root';
        $vendorFlag = '--marketplace-vendor=';
        if ($args && (!$flat || count($args) > 2 || (isset($args[1]) && !str_starts_with($args[1], $vendorFlag)))) {
            throw new InvalidArgumentException('Usage: php scripts/package_module.php [--module-root [--marketplace-vendor=NAME]]');
        }
        $vendor = isset($args[1]) ? substr($args[1], strlen($vendorFlag)) : null;
        $path = ModulePackage::build(dirname(__DIR__) . '/dist', $flat, $vendor);
        echo "Created $path\n";
        if ($flat) {
            echo $vendor === null ? "Marketplace Vendor Name not checked.\n" : "Supplied Vendor Name matches composer.json.\n";
        }
    } catch (Throwable $e) {
        fwrite(STDERR, $e->getMessage() . "\n");
        exit(1);
    }
}
