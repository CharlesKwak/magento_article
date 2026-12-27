<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Import;

/** Replace explicitly mapped featured images and quoted image sources in HTML, offline. */
final class MediaMap
{
    public function __construct(private array $map = [])
    {
        foreach ($map as $source => $target) {
            if (!is_string($source) || $source === '' || !is_string($target) || $target === '') {
                throw new \InvalidArgumentException('Each media mapping needs a source and destination string.');
            }
            self::validate($target);
        }
    }

    public function apply(array $data): array
    {
        if (!empty($data['featured_image'])) {
            $image = $this->map[$data['featured_image']] ?? $data['featured_image'];
            self::validate($image);
            $data['featured_image'] = $image;
        }
        if ($this->map) {
            $data['content'] = preg_replace_callback(
                '~(<img\b[^>]*?\s+src\s*=\s*)(["\'])([^"\']+)\2~i',
                function ($m) {
                    $source = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if (!isset($this->map[$source])) {
                        return $m[0];
                    }
                    $target = $this->map[$source];
                    if (!preg_match('#^https?://#i', $target)) {
                        throw new \InvalidArgumentException('Use an absolute URL for a mapped inline image.');
                    }
                    return $m[1] . $m[2] . htmlspecialchars($target, ENT_QUOTES, 'UTF-8') . $m[2];
                },
                $data['content']
            ) ?? throw new \InvalidArgumentException('Could not map inline image sources.');
        }
        return $data;
    }

    private static function validate(string $image): void
    {
        if (preg_match('#^https?://#i', $image) && filter_var($image, FILTER_VALIDATE_URL)
            && parse_url($image, PHP_URL_USER) === null
        ) {
            return;
        }
        if (!preg_match('~^/?[\pL\pN_][\pL\pN_./ -]*\.(jpe?g|png|webp|gif)$~iuD', $image)
            || str_contains($image, '..') || str_contains($image, '//')
        ) {
            throw new \InvalidArgumentException('Expected an HTTP(S) URL or a safe media-relative image path.');
        }
    }
}
