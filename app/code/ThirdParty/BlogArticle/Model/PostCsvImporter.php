<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\File\Csv;
use ThirdParty\BlogArticle\Api\Data\PostInterface;
use ThirdParty\BlogArticle\Api\Data\PostInterfaceFactory;
use ThirdParty\BlogArticle\Api\PostRepositoryInterface;
use ThirdParty\BlogArticle\Model\Import\MediaMap;
use ThirdParty\BlogArticle\Model\Import\PostCsvProfile;
use ThirdParty\BlogArticle\Model\Import\PostReferences;
use ThirdParty\BlogArticle\Model\Import\RedirectManifest;
use ThirdParty\BlogArticle\Model\Import\WordPressCsvMapper;

class PostCsvImporter
{
    public const REQUIRED = ['title', 'content'];
    public const FORMAT_NATIVE = 'native';
    public const FORMAT_WORDPRESS = 'wordpress';
    public const FORMAT_MAGEFAN = 'magefan';
    public const FORMAT_MAGEPLAZA = 'mageplaza';

    public function __construct(
        private Csv $csv,
        private PostRepositoryInterface $postRepository,
        private PostInterfaceFactory $postFactory,
        private PostFactory $postModelFactory,
        private WordPressCsvMapper $wordPressCsvMapper,
        private PostProductLink $postProductLink,
        private PostReferences $references,
        private UrlKeyGenerator $keys
    ) {
    }

    /**
     * Validate all rows before the first save. Each post and its links share one repository write.
     * @return array{created:int,updated:int,skipped:int,errors:string[],redirects:array}
     */
    public function import(
        string $filePath,
        bool $dryRun = false,
        bool $update = false,
        string $format = self::FORMAT_NATIVE,
        array $mediaMap = []
    ): array {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new LocalizedException(__('CSV file is not readable: %1', $filePath));
        }
        $format = strtolower(trim($format));
        $formats = [self::FORMAT_NATIVE, self::FORMAT_WORDPRESS, self::FORMAT_MAGEFAN, self::FORMAT_MAGEPLAZA];
        if (!in_array($format, $formats, true)) {
            throw new LocalizedException(__('Unknown import format "%1".', $format));
        }

        $this->csv->setDelimiter(',');
        $this->csv->setEnclosure('"');
        $rows = $this->csv->getData($filePath);
        if (count($rows) < 2) {
            throw new LocalizedException(__('CSV must include a header row and at least one data row.'));
        }
        $profile = new PostCsvProfile($rows[0], $format, $this->wordPressCsvMapper);
        $media = new MediaMap($mediaMap);
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => [], 'redirects' => []];
        $plans = [];
        $sources = [];
        $targets = [];

        for ($i = 1, $n = count($rows); $i < $n; $i++) {
            if (!array_filter($rows[$i], static fn ($value) => trim((string) $value) !== '')) {
                continue;
            }
            $line = $i + 1;
            try {
                $data = $media->apply($profile->row($rows[$i]));
                $post = $this->prepare($data, $update, $format);
                $key = $post->getUrlKey();
                if (isset($targets[$key])) {
                    throw new \InvalidArgumentException('Duplicate destination URL key "' . $key . '".');
                }
                $source = $data['source_url'] ?? '';
                if ($source !== '') {
                    $index = strtolower(rtrim($source, '/'));
                    if (isset($sources[$index])) {
                        throw new \InvalidArgumentException('Duplicate legacy path "' . $source . '".');
                    }
                    RedirectManifest::record($source, $key, (int) $post->getStoreId());
                    $sources[$index] = true;
                }
                $targets[$key] = true;
                $plans[$line] = [$post, $source];
            } catch (\Exception $e) {
                $result['errors'][] = sprintf('Line %d: %s', $line, $e->getMessage());
            }
        }
        if ($result['errors']) {
            $result['skipped'] = count($plans) + count($result['errors']);
            return $result;
        }

        foreach ($plans as $line => [$post, $source]) {
            try {
                $action = $post->getPostId() ? 'updated' : 'created';
                $saved = $dryRun ? $post : $this->postRepository->save($post);
                ++$result[$action];
                if ($source !== '') {
                    $record = RedirectManifest::record($source, $saved->getUrlKey(), (int) $saved->getStoreId());
                    if ($record) {
                        $result['redirects'][] = $record;
                    }
                }
            } catch (\Exception $e) {
                $result['errors'][] = sprintf('Line %d: %s', $line, $e->getMessage());
                $result['skipped'] = count($plans) - $result['created'] - $result['updated'];
                break;
            }
        }
        return $result;
    }

    private function prepare(array $data, bool $update, string $format): PostInterface
    {
        if ($data['title'] === '' || $data['content'] === '') {
            throw new LocalizedException(__('title and content are required.'));
        }
        foreach (['title' => 255, 'author' => 255, 'excerpt' => 1024, 'meta_title' => 255,
            'meta_description' => 512, 'meta_robots' => 32, 'featured_image' => 512] as $field => $limit) {
            if (mb_strlen($data[$field] ?? '', 'UTF-8') > $limit) {
                throw new \InvalidArgumentException($field . ' is longer than ' . $limit . ' characters.');
            }
        }
        $source = ($data['url_key'] ?? '') !== '' ? $data['url_key'] : $data['title'];
        $key = $this->keys->slugify($source);
        if ($key === '' || strlen($key) > 255 || in_array($key, UrlKeyGenerator::RESERVED, true)) {
            throw new \InvalidArgumentException('Choose a unique ASCII url_key outside reserved blog routes.');
        }
        $existing = $this->postModelFactory->create()->load($key, 'url_key');
        if ($existing->getId() && (!$update || ($data['url_key'] ?? '') === '')) {
            throw new LocalizedException(__('URL key "%1" already exists (supply url_key and --update to overwrite).', $key));
        }
        $post = $existing->getId()
            ? $this->postRepository->getById((int) $existing->getId(), false)
            : $this->postFactory->create();

        $data = $this->references->resolve($data);
        $post->setTitle($data['title']);
        $post->setContent($data['content']);
        $post->setUrlKey($key);
        $status = strtolower($data['status'] ?? '');
        if ($status !== '') {
            $post->setIsActive(match ($status) {
                'enabled', '1' => 1,
                'disabled', '0' => 0,
                default => throw new \InvalidArgumentException('Invalid post status.'),
            });
        } elseif (!$existing->getId()) {
            $post->setIsActive($format === self::FORMAT_NATIVE ? 1 : 0);
        }
        if (isset($data['store_id']) && $data['store_id'] !== '') {
            if ($existing->getId() && (int) $post->getStoreId() !== (int) $data['store_id']) {
                throw new \InvalidArgumentException('The existing post belongs to a different store scope.');
            }
            $post->setStoreId((int) $data['store_id']);
        }
        if (array_key_exists('category_id', $data)) {
            $post->setCategoryId($data['category_id']);
        }
        if (isset($data['tag_ids'])) {
            $post->setTagIds($data['tag_ids']);
        }
        if (isset($data['product_skus'])) {
            $post->setProductIds($this->postProductLink->resolveProductIds($data['product_skus']));
        }
        if (isset($data['author'])) {
            $post->setAuthor($data['author']);
        }
        if (isset($data['excerpt'])) {
            $post->setExcerpt($data['excerpt']);
        }
        if (isset($data['published_at'])) {
            $post->setPublishedAt(PublicationDate::normalize($data['published_at']) ?? '');
        }
        if (isset($data['meta_title'])) {
            $post->setMetaTitle($data['meta_title']);
        }
        if (isset($data['meta_description'])) {
            $post->setMetaDescription($data['meta_description']);
        }
        if (isset($data['meta_robots'])) {
            $post->setMetaRobots(strtoupper($data['meta_robots']));
        }
        if (isset($data['featured_image'])) {
            $post->setFeaturedImage($data['featured_image']);
        }
        return $post;
    }
}
