<?php
declare(strict_types=1);

use Magento\Framework\File\Csv;
use Magento\Framework\Filesystem;
use PHPUnit\Framework\TestCase;
use ThirdParty\BlogArticle\Api\Data\{PostInterface, PostInterfaceFactory};
use ThirdParty\BlogArticle\Api\PostRepositoryInterface;
use ThirdParty\BlogArticle\Model\{Post, PostCsvExporter, PostCsvImporter, PostFilter, PostProductLink, PostTagLink};
use ThirdParty\BlogArticle\Model\Data\Post as PostData;
use ThirdParty\BlogArticle\Model\Import\{PostReferences, WordPressCsvMapper};
use ThirdParty\BlogArticle\Model\ResourceModel\Category\CollectionFactory as Categories;
use ThirdParty\BlogArticle\Model\ResourceModel\Post\CollectionFactory as Posts;
use ThirdParty\BlogArticle\Model\ResourceModel\Tag\CollectionFactory as Tags;
use ThirdParty\BlogArticle\Model\UrlKeyGenerator;

require_once __DIR__ . '/MigrationFixtures.php';

final class PostMigrationTest extends TestCase
{
    use MigrationFixtures;

    private array $saved = [];

    private function importer(bool $existing = false): PostCsvImporter
    {
        $repository = $this->createMock(PostRepositoryInterface::class);
        $repository->method('save')->willReturnCallback(function (PostInterface $input) {
            $output = clone $input;
            $output->setPostId($input->getPostId() ?? 51);
            $this->saved[] = $output;
            return $output;
        });
        $repository->method('getById')->willReturn(
            (new PostData())->setPostId(41)->setStoreId(3)->setIsActive(0)->setProductIds([17])
        );
        $links = $this->createMock(PostProductLink::class);
        $links->expects(self::never())->method('setProductsFromInput');
        $links->method('resolveProductIds')->willReturnCallback(static fn (string $input) => match ($input) {
            'sku:00123,sku:Cup%2C%20red' => [7, 9],
            'sku:00123' => [7],
            '' => [],
            default => throw new InvalidArgumentException('Missing SKU'),
        });

        $categories = $this->createMock(Categories::class);
        $tags = $this->createMock(Tags::class);
        foreach ([$categories, $tags] as $factory) {
            $factory->method('create')->willReturnCallback(static fn () => new class {
                private int $id;
                public function addFieldToFilter($field, $args)
                {
                    $this->id = match ($args['eq']) {
                        'Clothing', 6 => 6,
                        'Red', 8 => 8,
                        'Summer', 9 => 9,
                        default => 0,
                    };
                }
                public function getSize() { return $this->id ? 1 : 0; }
                public function getFirstItem() { return new Post(['id' => $this->id]); }
            });
        }
        return new PostCsvImporter(
            new Csv(),
            $repository,
            new PostInterfaceFactory(),
            $this->posts($existing),
            new WordPressCsvMapper(),
            $links,
            new PostReferences($categories, $tags, $this->stores()),
            new UrlKeyGenerator($this->createMock(Posts::class))
        );
    }

    private function write(array $rows): void
    {
        (new Csv())->appendData($this->file, $rows);
    }

    public function testProductReferencesSurviveExportAndNewPostCreation(): void
    {
        $products = $this->createMock(PostProductLink::class);
        $products->expects(self::once())->method('getProductSkusForPost')->with(59, true)
            ->willReturn(['00123', 'Cup, red']);
        $tags = $this->createMock(PostTagLink::class);
        $tags->method('getTagIdsForPost')->willReturn([8, 9]);
        $collection = new class extends \ThirdParty\BlogArticle\Model\ResourceModel\Post\Collection {
            public function __construct()
            {
                $this->_items[] = new Post([
                    'id' => 59, 'title' => 'Summer', 'content' => 'Tea', 'url_key' => 'summer',
                    'category_id' => 6, 'is_active' => 1, 'store_id' => 3,
                ]);
            }
        };
        $factory = $this->createMock(Posts::class);
        $factory->method('create')->willReturn($collection);
        $export = new PostCsvExporter(
            new Csv(), new Filesystem(), $factory, $tags, $this->createMock(PostFilter::class), $products
        );
        self::assertSame(1, $export->export($this->file)['count']);
        self::assertStringContainsString('sku:00123,sku:Cup%2C%20red', file_get_contents($this->file));
        $result = $this->importer()->import($this->file);
        self::assertSame([], $result['errors']);
        self::assertSame(1, $result['created']);
        self::assertSame(51, $this->saved[0]->getPostId());
        self::assertSame([7, 9], $this->saved[0]->getProductIds());
        self::assertSame([8, 9], $this->saved[0]->getTagIds());
        self::assertSame(6, $this->saved[0]->getCategoryId());
    }

    public function testWordPressPreservesSourcePathTimeTermsMediaAndNumericSku(): void
    {
        $this->write([
            ["\xEF\xBB\xBFpost_title", 'post_content', 'post_name', 'permalink', 'post_status', 'post_date_gmt',
                'post_date', 'categories', 'tags', 'featured_image_url', 'product_skus'],
            ['Summer', '<img src="https://old.example/item.jpg">', 'summer', 'https://old.example/news/2025/cup/',
                'draft', '2025-03-01 10:00:00', '2025-03-01 19:00:00', 'Clothing', 'Red|Summer',
                'https://old.example/item.jpg', 'sku:00123'],
        ]);
        $map = ['https://old.example/item.jpg' => 'https://new.example/cup.jpg'];
        $importer = $this->importer();
        $plan = $importer->import($this->file, true, false, 'wordpress', $map);
        self::assertSame([], $this->saved);
        self::assertSame([['news/2025/cup/', 'blog/summer', '301', '0']], $plan['redirects']);
        self::assertSame($plan, $importer->import($this->file, false, false, 'wordpress', $map));
        $saved = $this->saved[0];
        self::assertSame(0, $saved->getIsActive());
        self::assertSame('2025-03-01 10:00:00', $saved->getPublishedAt());
        self::assertSame(6, $saved->getCategoryId());
        self::assertSame([8, 9], $saved->getTagIds());
        self::assertSame('https://new.example/cup.jpg', $saved->getFeaturedImage());
        self::assertSame('<img src="https://new.example/cup.jpg">', $saved->getContent());
        self::assertSame([7], $saved->getProductIds());
    }

    public function testVendorSnapshotsAreNormalizedForEachProfile(): void
    {
        foreach ([
            'magefan' => ['title', 'content', 'identifier', 'is_active', 'publish_time', 'featured_img', 'short_content', 'store_id'],
            'mageplaza' => ['name', 'post_content', 'url_key', 'enabled', 'publish_date', 'image', 'short_description', 'store_ids'],
        ] as $profile => $header) {
            $this->write([$header, ['Cup', '<p>Tea</p>', 'cup', '1', '2025-01-01 10:00:00', 'cup.jpg', 'Summary', '3']]);
            $result = $this->importer()->import($this->file, false, false, $profile);
            self::assertSame([], $result['errors']);
            $saved = array_pop($this->saved);
            self::assertSame('Cup', $saved->getTitle());
            self::assertSame('<p>Tea</p>', $saved->getContent());
            self::assertSame('cup', $saved->getUrlKey());
            self::assertSame('Summary', $saved->getExcerpt());
            self::assertSame(3, $saved->getStoreId());
            self::assertSame(1, $saved->getIsActive());
            self::assertSame('cup.jpg', $saved->getFeaturedImage());
        }
    }

    public function testInvalidRowsBlockEveryWriteAndFailDryRun(): void
    {
        $this->write([
            ['title', 'content', 'url_key', 'store_id', 'published_at', 'featured_image', 'tag_ids', 'product_skus'],
            ['Good', 'ok', 'good', '3', '', 'one.jpg', '', 'sku:00123'],
            ['Bad SKU', 'bad', 'missing', '', '', '', '', 'sku:bad'],
            ['Duplicate', 'bad', 'Good!', '', '', '', '', ''],
            ['Bad time', 'bad', 'time', '', '2023-02-29 12:00:00', '', '', ''],
            ['Bad path', 'bad', 'image', '', '', '../image.png', '', ''],
            ['Bad store', 'bad', 'store', '1,3', '', '', '', ''],
            ['Bad tag', 'bad', 'tags', '3', '', '', '8,51', ''],
            ['Short row', 'bad', 'short'],
        ]);
        $importer = $this->importer();
        $result = $importer->import($this->file, true);
        self::assertSame($result, $importer->import($this->file));
        self::assertCount(7, $result['errors']);
        self::assertStringContainsString('Missing SKU', $result['errors'][0]);
        self::assertSame(8, $result['skipped']);
        self::assertSame([], $this->saved);
    }

    public function testSuppliedSamplesPassPreflightAndCommandExposesAllProfilesAndOperations(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['native' => 'posts_import_sample.csv', 'wordpress' => 'wordpress_posts_import_sample.csv'] as $format => $sample) {
            $result = $this->importer()->import($root . '/docs/samples/' . $sample, true, false, $format);
            self::assertSame([], $result['errors']);
            self::assertSame(2, $result['created']);
        }
        self::assertSame([], $this->saved);
        $command = file_get_contents($root . '/app/code/ThirdParty/BlogArticle/Console/Command/PostImportCommand.php');
        foreach (['native|wordpress|magefan|mageplaza', 'redirect-map', 'media-map', 'redirects', 'source-prefix', 'store-id'] as $name) {
            self::assertStringContainsString($name, $command);
        }
    }

    public function testExplicitUpdatePreservesOmittedLinksAndRejectsAnotherStore(): void
    {
        $importer = $this->importer(true);
        $this->write([['title', 'content', 'url_key'], ['New title', 'Tea', 'guide']]);
        self::assertSame(1, $importer->import($this->file)['skipped']);
        self::assertSame(1, $importer->import($this->file, false, true)['updated']);
        self::assertSame([17], $this->saved[0]->getProductIds());
        self::assertSame(0, $this->saved[0]->getIsActive());
        $this->write([['title', 'content', 'url_key', 'store_id'], ['New title', 'Tea', 'guide', '0']]);
        self::assertSame(1, $importer->import($this->file, false, true)['skipped']);
        self::assertCount(1, $this->saved);
    }
}
