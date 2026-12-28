<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReleaseMetadataTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../';
    private const MODULE = 'app/code/ThirdParty/BlogArticle/';

    private function composer(): array
    {
        return json_decode(file_get_contents(self::ROOT . 'composer.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testComposerLoadsTheMagentoModule(): void
    {
        $composer = $this->composer();
        self::assertSame('thirdparty/module-blog-article', $composer['name']);
        self::assertSame('magento2-module', $composer['type']);
        self::assertSame(['php' => '>=8.3'], $composer['require']);
        self::assertSame('>=8.3', $composer['extra']['magento']['php']);
        self::assertSame('^103.0.8', $composer['extra']['magento']['framework']);
        $lock = json_decode(file_get_contents(self::ROOT . 'composer.lock'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($composer['require'], $lock['platform']);
        self::assertSame([], $lock['packages']);
        self::assertContains(self::MODULE . 'registration.php', $composer['autoload']['files']);
        self::assertSame(self::MODULE, $composer['autoload']['psr-4']['ThirdParty\\BlogArticle\\']);
    }

    public function testMagentoAndComposerVersionsMatch(): void
    {
        $version = $this->composer()['version'];
        self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/D', $version);
        $config = simplexml_load_file(self::ROOT . self::MODULE . 'etc/module.xml');
        self::assertNotFalse($config);
        self::assertSame('ThirdParty_BlogArticle', (string) $config->module['name']);
        self::assertSame($version, (string) $config->module['setup_version']);
    }

    public function testNewestReleaseHeadingMatchesPackage(): void
    {
        $notes = file_get_contents(self::ROOT . 'docs/RELEASE_NOTES.md');
        self::assertSame(1, preg_match('/^##\h+\[?v?(\d+\.\d+\.\d+)\b/m', $notes, $match));
        self::assertSame($this->composer()['version'], $match[1]);
    }

    public static function versionedDocuments(): iterable
    {
        foreach ([
            'AGENTS.md',
            'README.md',
            'llms.txt',
            'docs/AI_DISCOVERY.md',
            'docs/ANALYTICS.md',
            'docs/COMMERCE_GUIDES.md',
            'docs/REVISIONS.md',
            'docs/SHOPPING.md',
            'docs/PATTERNS_AND_INSIGHTS.md',
            'docs/DIGEST.md',
            'docs/DEPENDENCIES_AND_SBOM.md',
            'docs/INSTALLATION_GUIDE.md',
            'docs/MIGRATION.md',
            'docs/MIGRATION_GUIDE.md',
            'docs/PACKAGIST.md',
            'docs/USER_GUIDE.md',
            'docs/geo/ANSWERS.md',
            'docs/geo/COMPARISON.md',
            'docs/geo/ENTITY.md',
            'docs/geo/FAQ.md',
            'docs/geo/README.md',
            'docs/screenshots/README.md',
        ] as $path) {
            yield $path => [$path];
        }
    }

    #[DataProvider('versionedDocuments')]
    public function testDocumentVersionMatchesPackage(string $path): void
    {
        // Check the leading release number, allowing later references to older versions in upgrade notes.
        $document = file_get_contents(self::ROOT . $path);
        self::assertSame(1, preg_match('/(?<![\d.])\d+\.\d+\.\d+\b/', $document, $match), $path);
        self::assertSame($this->composer()['version'], $match[0], $path);
    }
}
