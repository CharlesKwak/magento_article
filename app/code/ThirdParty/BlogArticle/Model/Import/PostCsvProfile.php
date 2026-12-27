<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Import;

use ThirdParty\BlogArticle\Model\PostCsvImporter;

/** CSV snapshots of published source schemas. The importer never opens a source database. */
final class PostCsvProfile
{
    private const ALIASES = [
        'magefan' => [
            'identifier' => 'url_key',
            'short_content' => 'excerpt',
            'featured_img' => 'featured_image',
            'publish_time' => 'published_at',
            'is_active' => 'status',
        ],
        'mageplaza' => [
            'name' => 'title',
            'post_content' => 'content',
            'short_description' => 'excerpt',
            'image' => 'featured_image',
            'publish_date' => 'published_at',
            'enabled' => 'status',
            'store_ids' => 'store_id',
        ],
    ];

    private array $headers = [];
    private ?int $gmtColumn = null;

    public function __construct(
        array $headers,
        private string $format,
        private WordPressCsvMapper $wordpress
    ) {
        foreach ($headers as $i => $name) {
            $key = strtolower(trim(ltrim((string) $name, "\xEF\xBB\xBF")));
            if ($format === 'wordpress') {
                if ($key === 'post_date_gmt') {
                    $this->gmtColumn = $i;
                }
                $key = $wordpress->mapHeader($key);
            } elseif (isset(self::ALIASES[$format])) {
                $key = self::ALIASES[$format][$key] ?? match ($key) {
                    'permalink' => 'source_url',
                    'author_name' => 'author',
                    'categories' => 'category_names',
                    'tags' => 'tag_names',
                    default => $key,
                };
            }
            if ($key !== '' && in_array($key, $this->headers, true)
                && !($format === 'wordpress' && $key === 'published_at')
            ) {
                throw new \InvalidArgumentException('Duplicate CSV column mapping for ' . $key . '.');
            }
            $this->headers[$i] = $key;
        }
        foreach (PostCsvImporter::REQUIRED as $required) {
            if (!in_array($required, $this->headers, true)) {
                throw new \InvalidArgumentException('CSV is missing required column ' . $required . '.');
            }
        }
    }

    public function row(array $cells): array
    {
        // A missing trailing cell must never silently clear product or taxonomy links.
        while (count($cells) > count($this->headers) && end($cells) === '') {
            array_pop($cells);
        }
        if (count($cells) !== count($this->headers)) {
            throw new \InvalidArgumentException('CSV column count does not match the header.');
        }
        $data = [];
        foreach ($this->headers as $i => $key) {
            $value = trim((string) $cells[$i]);
            if (!mb_check_encoding($value, 'UTF-8')) {
                throw new \InvalidArgumentException('CSV columns must contain valid UTF-8.');
            }
            if ($key !== '' && ($value !== '' || !isset($data[$key]))) {
                $data[$key] = $value;
            }
        }
        if ($this->format === 'wordpress') {
            $gmt = $this->gmtColumn !== null ? trim((string) $cells[$this->gmtColumn]) : '';
            if ($gmt !== '' && $gmt !== '0000-00-00 00:00:00') {
                $data['published_at'] = $gmt;
            }
            $data = $this->wordpress->normalizeRow($data);
        }
        if (($data['source_url'] ?? '') !== '') {
            $data['source_url'] = RedirectManifest::sourcePath($data['source_url']);
            if (($data['url_key'] ?? '') === '') {
                $data['url_key'] = pathinfo($data['source_url'], PATHINFO_FILENAME);
            }
        }
        return $data;
    }
}
