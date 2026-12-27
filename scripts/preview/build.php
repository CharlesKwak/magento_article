<?php
declare(strict_types=1);

use ThirdParty\BlogArticle\Model\Post;

if (PHP_SAPI !== 'cli') {
    exit;
}

// Standalone fixture build. No Magento installation or database required.
$root = dirname(__DIR__, 2);
$module = $root . '/app/code/ThirdParty/BlogArticle';
$front = $module . '/view/frontend';
require $root . '/tests/stubs/MagentoFrameworkStubs.php';
require $module . '/Model/Post.php';
require __DIR__ . '/PreviewBlock.php';
$stories = require __DIR__ . '/stories.php';

// Templates pass this format hint to formatDate() even on PHP builds without intl.
if (!class_exists(IntlDateFormatter::class)) {
    final class IntlDateFormatter
    {
        public const MEDIUM = 2;
    }
}

function __(string $phrase, ...$values): string
{
    global $dictionary;
    return preg_replace_callback('/%(\d+)/', fn($m) => $values[$m[1] - 1] ?? $m[0], $dictionary[$phrase] ?? $phrase);
}

function coverImage(string $file, int $id): array
{
    if (is_file($file)) {
        [$width, $height] = getimagesize($file);
        $cover = 'data:image/webp;base64,' . base64_encode(file_get_contents($file));
    } else {
        // Keep the sample portable in source archives without the optional media.
        $width = 800;
        $height = 450;
        $paper = ['#ded5c4', '#b1aa91', '#57686a', '#c59579', '#d8d2c7', '#abc1b9'][($id - 1) % 6];
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 450">'
            . '<rect width="800" height="450" fill="' . $paper . '"/>'
            . '<circle cx="' . (150 + 70 * $id) . '" cy="180" r="128" fill="#fff6dc"/>'
            . '<ellipse cx="400" cy="385" rx="200" ry="16" fill="#263839" opacity=".2"/>'
            . '<path fill="#354f50" d="M300 127h200c-105 135 138 95-25 256H325c-163-161 80-121-25-256"/>'
            . '</svg>';
        $cover = 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
    return ['cover' => $cover, 'dimensions' => compact('width', 'height')];
}

$korean = [];
$handle = fopen($module . '/i18n/ko_KR.csv', 'r');
while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
    if (isset($row[1])) {
        $korean[$row[0]] = $row[1];
    }
}
fclose($handle);

// Read the Magento handles so feature teams only register each stylesheet once.
$sheets = [];
foreach (['default', 'blog_index_index', 'blog_post_view'] as $handleName) {
    $layout = simplexml_load_file("$front/layout/$handleName.xml", options: LIBXML_NONET);
    if ($layout === false) {
        throw new RuntimeException("Cannot parse $handleName.xml");
    }
    foreach ($layout->head->css as $asset) {
        if (preg_match('~^ThirdParty_BlogArticle::css/([a-z0-9_-]+\.css)$~', (string) $asset['src'], $match)) {
            $sheets[$match[1]] = true;
        }
    }
}
$styles = '';
foreach (array_keys($sheets) as $sheet) {
    $file = "$front/web/css/$sheet";
    if (!is_readable($file)) {
        throw new RuntimeException("Cannot load $sheet");
    }
    $styles .= "\n/* $sheet */\n" . file_get_contents($file);
}

$output = $root . '/dist/preview';
if (!is_dir($output) && !mkdir($output, 0775, true)) {
    throw new RuntimeException("Could not create $output");
}

foreach (['en' => 'index.html', 'ko' => 'ko.html'] as $language => $filename) {
    $dictionary = $language === 'ko' ? $korean : [];
    $block = new PreviewBlock(
        $language,
        $stories['categories'][$language],
        $stories['tags'][$language],
        $front . '/templates'
    );
    $metadata = [];
    foreach ($stories['posts'] as $id => $story) {
        ['date' => $date, 'category' => $category, 'labels' => $labels, 'views' => $views] = $story;
        [$author, $title, $excerpt, $first, $second] = $story[$language];
        $post = new Post(compact('id', 'category', 'labels', 'author', 'title', 'excerpt') + [
            'view_count' => $views, 'published_at' => $date, 'sections' => [$first, $second],
        ] + coverImage($root . "/docs/screenshots/media/cover-$id.webp", $id));
        $block->posts[] = $post;
        $metadata[$block->getPostUrl($post)] = compact('date', 'category', 'labels', 'views', 'title');
    }

    $config = [
        'posts' => $metadata,
        'clear' => __('Clear all filters'),
        'empty' => __('No posts matched your search.'),
        'summary' => __('Posts (%1)'),
        'results' => __('Results for “%1” (%2)'),
    ];
    $sidebar = clone $block;
    $popular = $block->posts;
    usort($popular, fn($a, $b) => $b->getViewCount() <=> $a->getViewCount());

    ob_start();
    require __DIR__ . '/layout.phtml';
    $html = ob_get_clean();
    if (file_put_contents("$output/$filename", $html) !== strlen($html)) {
        throw new RuntimeException("Could not save $filename");
    }
    echo "Wrote $output/$filename\n";
}
