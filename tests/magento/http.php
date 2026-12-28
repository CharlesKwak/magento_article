<?php
declare(strict_types=1);

if (getenv('BLOG_INTEGRATION_FIXTURE') !== 'yes') {
    throw new RuntimeException('Use the disposable Magento test service.');
}
$curl = curl_init();
curl_setopt_array($curl, [
    CURLOPT_COOKIEFILE => '',
    CURLOPT_RESOLVE => ['shop:8080:127.0.0.1'],
    CURLOPT_NOPROXY => '*',
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 45,
]);
$check = static function ($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$fetch = static function ($path, $post = null, $status = 200) use ($curl, $check) {
    curl_setopt($curl, CURLOPT_URL, 'http://shop:8080/' . ltrim($path, '/'));
    if ($post !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
    } else {
        curl_setopt($curl, CURLOPT_HTTPGET, true);
    }
    $result = curl_exec($curl);
    $actual = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $check($actual === $status, 'HTTP ' . $actual . ' on ' . strtok($path, '?'));
    return $result;
};
$results = $fetch('catalogsearch/result/?q=Guide');
if (($argv[1] ?? '') === '--guide-search') {
    $check(str_contains($results, 'data-guide-results') && str_contains($results, 'Blog Test Guide'),
        'Opt-in buying guide missing from catalog search');
    $check(str_contains($results, 'js/guide-search') && preg_match('/data-query="[1-9][0-9]*"/', $results),
        'Missing native query identifier after a repeat search');
    echo "Opt-in buying guides on the Magento catalog search page passed.\n";
    exit;
}
$check(!str_contains($results, 'data-guide-results') && !str_contains($results, 'js/guide-search'),
    'Guide discovery or tracking enabled by default');
$list = $fetch('blog/');
$check(str_contains($list, 'Blog Test Guide') && str_contains($list, 'application/feed+json'), 'List and alternate feed');
$article = $fetch('blog/blog-test-guide');
$check(str_contains($article, 'Blog QA Simple') && str_contains($article, '$19.95'), 'Missing guest catalog price.');
$check(!str_contains($article, 'BLOG-QA-DISABLED') && !str_contains($article, 'Blog QA Disabled'), 'Disabled product visible.');
$check(!str_contains($article, 'js/blog-analytics'), 'Tracking enabled without configuration.');
$check(str_contains($article, 'js/blog-webmcp') && str_contains($article, 'data-article-url'), 'Discovery metadata');
$check(substr_count($article, 'data-blog-product-id=') === 1, 'Inline product count');
$check(!str_contains($article, '[blog-products]'), 'Unreplaced product marker');
$check(str_contains($fetch('blog/llms.txt'), 'Blog Test Guide'), 'Index missing guide');
$feed = json_decode($fetch('blog/discovery/feed/'), true, 512, JSON_THROW_ON_ERROR);
$check(in_array('Blog Test Guide', array_column($feed['items'], 'title'), true), 'Missing feed item');
$check(!in_array('Welcome to the blog', array_column($feed['items'], 'title'), true), 'Draft in feed');
$search = json_decode($fetch('blog/discovery/search/?q=guide'), true, 512, JSON_THROW_ON_ERROR);
$check(in_array('Blog Test Guide', array_column($search['items'], 'title'), true), 'Search returned no matching item');
$doc = new DOMDocument();
$doc->loadHTML($article, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
$xpath = new DOMXPath($doc);
$image = $xpath->query('//img[@alt="Guide fixture"]')->item(0);
$check($image && str_ends_with($image->getAttribute('src'), '/media/wysiwyg/blog-qa.jpg')
    && !$image->hasAttribute('onerror'), 'Inline article image rendering');
$form = $xpath->query('//form[@data-blog-add-cart]')->item(0);
$check($form !== null, 'No direct cart form.');
$fields = [];
foreach ($form->getElementsByTagName('input') as $input) {
    $fields[$input->getAttribute('name')] = $input->getAttribute('value');
}
$id = (int) $fields['blog_post_id'];
$copy = $fetch('blog/discovery/markdown/?id=' . $id);
$check(str_contains($copy, 'Blog Test Guide') && !str_contains($copy, '[blog-products]'), 'Markdown output');
$fetch('blog/discovery/article/?id=' . $id . '&preview=1', null, 404);
$path = parse_url($form->getAttribute('action'), PHP_URL_PATH);
$check(str_starts_with($path, '/checkout/cart/add/'), 'Unexpected cart action');
$check(!empty($fields['form_key']) && !empty($fields['product']), 'Missing cart parameters');
// Magento_PageCache's formKey widget synchronizes the input and guest cookie on cached pages.
$fields['form_key'] = bin2hex(random_bytes(8));
curl_setopt($curl, CURLOPT_COOKIELIST, "shop\tFALSE\t/\tFALSE\t0\tform_key\t" . $fields['form_key']);
unset($fields['blog_post_id']);
$fetch($path, $fields, 302);
$cart = $fetch('checkout/cart/');
$check(str_contains($cart, 'Blog QA Simple'), 'Magento did not add the article product to the guest cart');
$selection = ['form_key' => $fields['form_key'], 'post_id' => $id, 'product_id' => $fields['product'],
    'source_id' => $fields['product'], 'role' => 'primary'];
$add = static fn (array $values) => json_decode($fetch('blog/shopping/add/', $values), true, 16, JSON_THROW_ON_ERROR);
$check(($add($selection)['added'] ?? null) === true, 'Valid multi-add choice failed');
$selection['role'] = 'extras';
$check(($add($selection)['added'] ?? null) === false, 'Unrelated multi-add choice accepted');
echo "Storefront list, product card, discovery endpoints, preview exclusion and guest cart passed.\n";
