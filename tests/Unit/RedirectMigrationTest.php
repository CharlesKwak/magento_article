<?php
declare(strict_types=1);

namespace Magento\Framework\App\Route {
    interface ConfigInterface
    {
        public function getRouteByFrontName($frontName, $scope = null);
    }
}

namespace Magento\Cms\Model\ResourceModel {
    class Page
    {
        public function checkIdentifier($identifier, $storeId) { return $identifier === 'news/cms'; }
    }
}

namespace Magento\UrlRewrite\Model {
    interface UrlFinderInterface
    {
        public function findOneByData(array $data);
    }

    class UrlRewriteFactory
    {
        public function create() { return new \ThirdParty\BlogArticle\Model\Post(); }
    }
}

namespace Magento\UrlRewrite\Model\ResourceModel {
    class UrlRewrite implements \Magento\UrlRewrite\Model\UrlFinderInterface
    {
        public array $rows = [];
        public function findOneByData(array $data)
        {
            foreach ($this->rows as $record) {
                if ($record['request_path'] === $data['request_path'] && $record['store_id'] === $data['store_id']) {
                    return new \ThirdParty\BlogArticle\Model\Post($record);
                }
            }
            return null;
        }
        public function save($model)
        {
            $id = count($this->rows) + 1;
            $this->rows[$id] = $model->getData() + ['url_rewrite_id' => $id];
        }
        public function load($model, $id) { $model->setData($this->rows[$id]); }
        public function delete($model) { unset($this->rows[$model->getUrlRewriteId()]); }
        public function getConnection() { return $this; }
        public function beginTransaction() {}
        public function commit() {}
        public function rollBack() {}
    }
}

namespace {
    use Magento\Cms\Model\ResourceModel\Page;
    use Magento\Framework\App\Route\ConfigInterface;
    use Magento\Framework\File\Csv;
    use Magento\UrlRewrite\Model\ResourceModel\UrlRewrite;
    use Magento\UrlRewrite\Model\UrlRewriteFactory;
    use PHPUnit\Framework\TestCase;
    use ThirdParty\BlogArticle\Model\Import\{RedirectManifest, RedirectMigration};
    use ThirdParty\BlogArticle\Model\PostVisibility;

    require_once __DIR__ . '/MigrationFixtures.php';

    final class RedirectMigrationTest extends TestCase
    {
        use MigrationFixtures;

        private function redirects(UrlRewrite $storage, bool $visible = true): RedirectMigration
        {
            $routes = $this->createMock(ConfigInterface::class);
            $routes->method('getRouteByFrontName')->willReturnCallback(static fn ($name) => $name === 'checkout');
            $visibility = $this->createMock(PostVisibility::class);
            $visibility->method('isVisible')->with(self::anything(), false, 3)->willReturn($visible);
            return new RedirectMigration(
                new Csv(), $this->stores(), $routes, new Page(), $storage, new UrlRewriteFactory(),
                $storage, $this->posts(true), $visibility
            );
        }

        public function testManifestDryRunApplyRepeatAndRollback(): void
        {
            $record = RedirectManifest::record('https://old.example/news/tea/', 'tea', 3);
            self::assertSame(['news/tea/', 'blog/tea', '301', '3'], $record);
            self::assertSame([], RedirectManifest::record('/blog/tea/', 'tea', 3));
            $manifest = $this->file . '.csv';
            RedirectManifest::write($manifest, [$record]);
            try {
                $storage = new UrlRewrite();
                $migration = $this->redirects($storage);
                self::assertSame(1, $migration->run($manifest, 'apply', 3, 'news', true));
                self::assertSame([], $storage->rows);
                self::assertSame(1, $migration->run($manifest, 'apply', 3, 'news', false));
                self::assertSame(301, $storage->rows[1]['redirect_type']);
                self::assertSame(0, $migration->run($manifest, 'apply', 3, 'news', false));
                self::assertSame(1, $migration->run($manifest, 'rollback', 3, 'news', true));
                self::assertCount(1, $storage->rows);
                self::assertSame(1, $migration->run($manifest, 'rollback', 3, 'news', false));
                self::assertSame([], $storage->rows);
                self::assertSame(0, $migration->run($manifest, 'rollback', 3, 'news', false));
            } finally {
                unlink($manifest);
            }
        }

        public function testBatchPreflightRejectsUnsafeOrConflictingPathsBeforeSaving(): void
        {
            $storage = new UrlRewrite();
            $migration = $this->redirects($storage);
            $first = RedirectManifest::record('news/old', 'new', 3);
            foreach ([
                ['news/bad', 'https://elsewhere.example', '301', '3'],
                ['news/../catalog', 'blog/tea', '301', '3'],
                ['news/%2e%2e/admin', 'blog/tea', '301', '3'],
                ['news/a', 'blog/tea', '302', '3'],
                ['news/a', 'blog/tea', '301', '4'],
                ['news/cms', 'blog/tea', '301', '3'],
                ['news/old/', 'blog/other', '301', '3'],
                ['news/item', 'blog/category', '301', '3'],
                ['checkout/item', 'blog/tea', '301', '3'],
            ] as $bad) {
                (new Csv())->appendData($this->file, [RedirectManifest::HEADER, $first, $bad]);
                try {
                    $migration->run($this->file, 'apply', 3, 'news', false);
                    self::fail('Unsafe record accepted.');
                } catch (InvalidArgumentException|RuntimeException $e) {
                    self::assertSame([], $storage->rows);
                }
            }
            (new Csv())->appendData($this->file, [RedirectManifest::HEADER, $first]);
            $this->expectException(RuntimeException::class);
            $this->redirects($storage, false)->run($this->file, 'apply', 3, 'news', false);
        }

        public function testLegacyBlogSuffixRequiresAnUnoccupiedPath(): void
        {
            $storage = new UrlRewrite();
            $migration = $this->redirects($storage);
            $legacy = RedirectManifest::record('blog/legacy.html', 'new', 3);
            (new Csv())->appendData($this->file, [RedirectManifest::HEADER, $legacy]);
            self::assertSame(1, $migration->run($this->file, 'apply', 3, 'blog', true));
            foreach (['blog/existing.html', 'blog/post/view', 'blog/search'] as $path) {
                (new Csv())->appendData($this->file, [RedirectManifest::HEADER, RedirectManifest::record($path, 'new', 3)]);
                try {
                    $migration->run($this->file, 'apply', 3, 'blog', false);
                    self::fail('Existing or protected blog route was reused.');
                } catch (RuntimeException $e) {
                    self::assertSame([], $storage->rows);
                }
            }
        }

        public function testNeverRemoveAModifiedRedirectOrOverrideAStoreRoute(): void
        {
            $storage = new UrlRewrite();
            $migration = $this->redirects($storage);
            $row = RedirectManifest::record('news/tea', 'tea', 3);
            (new Csv())->appendData($this->file, [RedirectManifest::HEADER, $row]);
            $migration->run($this->file, 'apply', 3, 'news', false);
            $storage->rows[1]['description'] = 'Maintained by store owner';
            foreach (['apply', 'rollback'] as $op) {
                try {
                    $migration->run($this->file, $op, 3, 'news', false);
                    self::fail('Merchant rewrite overwritten.');
                } catch (RuntimeException $e) {
                    self::assertSame('Maintained by store owner', $storage->rows[1]['description']);
                }
            }
            $this->expectException(InvalidArgumentException::class);
            $migration->run($this->file, 'apply', 3, 'checkout', true);
        }
    }
}
