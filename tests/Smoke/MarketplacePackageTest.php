<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../scripts/package_module.php';

final class MarketplacePackageTest extends TestCase
{
    // Independent snapshots of "replace" in github.com/magento/magento2 at
    // tags 2.4.8-p5 and 2.4.9. Component patch versions differ from the host version.
    private const VERSIONS = [
        'framework' => ['103.0.8-p5', '103.0.9'],
        'module-authorization' => ['100.4.8', '100.4.9'],
        'module-backend' => ['102.0.8-p5', '102.0.9'],
        'module-catalog' => ['104.0.8-p5', '104.0.9'],
        'module-catalog-inventory' => ['100.4.8', '100.4.9'],
        'module-catalog-search' => ['102.0.8', '102.0.9'],
        'module-checkout' => ['100.4.8-p5', '100.4.9'],
        'module-cms' => ['104.0.8-p5', '104.0.9'],
        'module-config' => ['101.2.8', '101.2.9'],
        'module-cookie' => ['100.4.8', '100.4.9'],
        'module-cron' => ['100.4.8', '100.4.9'],
        'module-customer' => ['103.0.8-p5', '103.0.9'],
        'module-email' => ['101.1.8-p4', '101.1.9'],
        'module-graph-ql' => ['100.4.8-p5', '100.4.9'],
        'module-page-cache' => ['100.4.8', '100.4.9'],
        'module-search' => ['101.1.8-p3', '101.1.9'],
        'module-sitemap' => ['100.4.7', '100.4.8'],
        'module-store' => ['101.1.8-p3', '101.1.9'],
        'module-theme' => ['101.1.8-p3', '101.1.9'],
        'module-ui' => ['101.2.8-p5', '101.2.9'],
        'module-url-rewrite' => ['102.0.7-p5', '102.0.8'],
        'module-webapi' => ['100.4.7-p5', '100.4.8'],
        'module-widget' => ['101.2.8-p5', '101.2.9'],
    ];

    public function testSellerMismatchStopsPackaging(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ModulePackage::build(sys_get_temp_dir(), true, 'different-vendor');
    }

    public function testModuleZipIsReproducibleAndInstallableByLayout(): void
    {
        $directory = sys_get_temp_dir() . '/blog-archive-' . bin2hex(random_bytes(8));
        $file = ModulePackage::build($directory, true);
        try {
            $hash = hash_file('sha256', $file);
            self::assertSame($file, ModulePackage::build($directory, true, 'thirdparty'));
            self::assertSame($hash, hash_file('sha256', $file));
            self::assertLessThanOrEqual(30_000_000, filesize($file));
            $zip = new ZipArchive();
            self::assertTrue($zip->open($file, ZipArchive::CHECKCONS));
            try {
                $composer = json_decode($zip->getFromName('composer.json'), true, 512, JSON_THROW_ON_ERROR);
                self::assertSame('thirdparty/module-blog-article', $composer['name']);
                self::assertSame('magento2-module', $composer['type']);
                self::assertSame(['GPL-2.0-only'], $composer['license']);
                self::assertSame(['registration.php'], $composer['autoload']['files']);
                self::assertSame(['ThirdParty\\BlogArticle\\' => ''], $composer['autoload']['psr-4']);
                self::assertSame([], array_intersect(
                    ['require-dev', 'autoload-dev', 'suggest', 'extra', 'source', 'dist', 'repositories', 'scripts'],
                    array_keys($composer)
                ));
                self::assertStringContainsString('GNU GENERAL PUBLIC LICENSE', $zip->getFromName('LICENSE'));
                self::assertStringContainsString('ThirdParty_BlogArticle', $zip->getFromName('registration.php'));
                $module = simplexml_load_string($zip->getFromName('etc/module.xml'))->module;
                self::assertSame('ThirdParty_BlogArticle', (string) $module['name']);
                self::assertSame((string) $module['setup_version'], $composer['version']);
                self::assertSame('thirdparty-blog-article-module-' . $composer['version'] . '.zip', basename($file));
                $names = [];
                for ($i = 0; $i < $zip->numFiles; ++$i) {
                    $names[] = $zip->getNameIndex($i);
                }
                self::assertDoesNotMatchRegularExpression(
                    '~(?:^|/)(?:\.|app/|tests?/|docs/|scripts/|vendor/|node_modules/|composer\.lock)~mi',
                    implode("\n", $names)
                );
                foreach (['etc/db_schema_whitelist.json', 'etc/schema.graphqls', 'Model/Post.php',
                    'view/frontend/templates/post/products.phtml', 'i18n/ko_KR.csv'] as $name) {
                    self::assertContains($name, $names);
                }
                $requires = $composer['require'];
                self::assertSame('>=8.3', $requires['php']);
                self::assertSame('^2 || ^3', $requires['psr/log']);
                self::assertSame('^6.4 || ^7.4', $requires['symfony/console']);
                self::assertCount(count(self::VERSIONS) + 3, $requires);
                foreach (self::VERSIONS as $package => [$patch, $next]) {
                    $minimum = preg_replace('/-p\d+$/', '', $patch);
                    self::assertSame('^' . $minimum, $requires['magento/' . $package], $package);
                    self::assertSame(explode('.', $minimum)[0], explode('.', $next)[0], $package);
                    self::assertTrue(version_compare($next, $minimum, '>='), $package);
                }
                foreach ($module->sequence->module as $dependency) {
                    $suffix = preg_replace('/(?<!^)[A-Z]/', '-$0', substr((string) $dependency['name'], 8));
                    self::assertArrayHasKey('magento/module-' . strtolower($suffix), $requires);
                }
            } finally {
                $zip->close();
            }
        } finally {
            unlink($file);
            rmdir($directory);
        }
    }
}
