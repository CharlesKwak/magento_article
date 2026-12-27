<?php
declare(strict_types=1);

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ProductFactory;
use Magento\Framework\App\Area;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\File\Csv;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Api\PostRepositoryInterface;
use ThirdParty\BlogArticle\Model\Import\RedirectManifest;
use ThirdParty\BlogArticle\Model\Import\RedirectMigration;
use ThirdParty\BlogArticle\Model\PostCsvExporter;
use ThirdParty\BlogArticle\Model\PostCsvImporter;
use ThirdParty\BlogArticle\Model\PostProductLink;

// Never run this fixture against a merchant installation.
if (PHP_SAPI !== 'cli' || getenv('BLOG_INTEGRATION_FIXTURE') !== 'yes') {
    throw new RuntimeException('The disposable Magento integration fixture is required.');
}

require getcwd() . '/app/bootstrap.php';

$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode(Area::AREA_ADMINHTML);
$stores = $om->get(StoreManagerInterface::class);
$storeId = 0;
foreach ($stores->getStores() as $store) {
    if ((int) $store->getId() > 0 && $store->getIsActive()) {
        $storeId = (int) $store->getId();
        $stores->setCurrentStore($storeId);
        break;
    }
}
if (!$storeId) {
    throw new RuntimeException('No active Magento store view.');
}

$check = static function (bool $valid, string $message): void {
    if (!$valid) {
        throw new RuntimeException($message);
    }
};
$resources = $om->get(ResourceConnection::class);
$db = $resources->getConnection();
$rewrites = $resources->getTableName('url_rewrite');
$products = $om->get(ProductRepositoryInterface::class);
$posts = $om->get(PostRepositoryInterface::class);
$links = $om->get(PostProductLink::class);
$importer = $om->get(PostCsvImporter::class);
$exporter = $om->get(PostCsvExporter::class);
$redirects = $om->get(RedirectMigration::class);
$csv = $om->create(Csv::class);
$csv->setDelimiter(',');
$csv->setEnclosure('"');
$key = 'blog-fixture-' . bin2hex(random_bytes(6));
$copy = $key . '-copy';
$sku = '00' . random_int(100000000, 999999999);
$prefix = 'oldjournal';
$path = $prefix . '/' . $key;
$lookup = static function () use ($db, $rewrites, $path, $storeId) {
    return $db->fetchRow(
        $db->select()->from($rewrites)->where('request_path = ?', $path)->where('store_id = ?', $storeId)
    );
};
$dir = BP . '/var/' . $key;
$check(mkdir($dir, 0700), 'Could not create a private CSV fixture directory.');

// Magento repositories use nested transactions. Keep all fixture writes inside one outer rollback.
$db->beginTransaction();
try {
    $product = $om->get(ProductFactory::class)->create();
    $product->setStoreId(0)
        ->setTypeId('simple')
        ->setAttributeSetId($product->getDefaultAttributeSetId())
        ->setWebsiteIds([(int) $stores->getStore($storeId)->getWebsiteId()])
        ->setSku($sku)
        ->setName($key)
        ->setUrlKey($key)
        ->setPrice(24.50)
        ->setWeight(1)
        ->setVisibility(Visibility::VISIBILITY_BOTH)
        ->setStatus(Status::STATUS_ENABLED);
    $productId = (int) $products->save($product)->getId();
    $check($productId > 0 && $productId !== (int) $sku, 'Expected a fixture ID distinct from the numeric SKU.');

    $csv->saveData($dir . '/input.csv', [
        ['title', 'content', 'url_key', 'status', 'store_id', 'product_skus', 'source_url'],
        ['Fixture guide', '<p>Numeric SKU</p>', $key, 'enabled', $storeId, $sku, $path],
    ]);
    $plan = $importer->import($dir . '/input.csv', true);
    $check($plan['created'] === 1 && !$plan['errors'], 'CSV preflight failed: ' . implode(', ', $plan['errors']));
    $result = $importer->import($dir . '/input.csv');
    $check($result === $plan, 'CSV save differed from preflight: ' . implode(', ', $result['errors']));
    $id = (int) $posts->getByUrlKey($key)->getPostId();
    $check($id > 0 && $links->getProductIdsForPost($id) === [$productId], 'New post lost its product link.');

    $exporter->export($dir . '/export.csv');
    $rows = $csv->getData($dir . '/export.csv');
    $headers = array_shift($rows);
    $fixture = null;
    foreach ($rows as $row) {
        $data = array_combine($headers, $row);
        if ($data['url_key'] === $key) {
            $fixture = $data;
            break;
        }
    }
    $check($fixture !== null && $fixture['product_skus'] === 'sku:' . $sku, 'Export lost the exact numeric SKU.');
    $fixture['url_key'] = $copy;
    $csv->saveData($dir . '/copy.csv', [$headers, array_values($fixture)]);
    $roundTrip = $importer->import($dir . '/copy.csv');
    $check($roundTrip['created'] === 1 && !$roundTrip['errors'], 'Reimport failed: ' . implode(', ', $roundTrip['errors']));
    $copyId = (int) $posts->getByUrlKey($copy)->getPostId();
    $check($copyId !== $id && $links->getProductIdsForPost($copyId) === [$productId], 'SKU round trip failed.');
    echo "Magento CSV create, numeric SKU and export/reimport passed.\n";

    $manifest = $dir . '/redirects.csv';
    RedirectManifest::write($manifest, $result['redirects']);
    $check($redirects->run($manifest, 'apply', $storeId, $prefix, true) === 1 && !$lookup(), 'Dry run wrote a redirect.');
    $check($redirects->run($manifest, 'apply', $storeId, $prefix, false) === 1, 'Expected one redirect.');
    $rewrite = $lookup();
    $check($rewrite && (int) $rewrite['redirect_type'] === 301 && $rewrite['target_path'] === 'blog/' . $key, 'Unexpected redirect.');
    $check($redirects->run($manifest, 'apply', $storeId, $prefix, false) === 0, 'Reapplying a redirect changed it.');

    $conflict = $dir . '/conflict.csv';
    RedirectManifest::write($conflict, [RedirectManifest::record($path, $copy, $storeId)]);
    $blocked = false;
    try {
        $redirects->run($conflict, 'apply', $storeId, $prefix, false);
    } catch (RuntimeException $error) {
        if (!str_contains($error->getMessage(), 'existing rewrite conflicts')) {
            throw $error;
        }
        $blocked = true;
    }
    $check($blocked && $lookup() === $rewrite, 'A competing redirect replaced the original.');
    $check($redirects->run($manifest, 'rollback', $storeId, $prefix, true) === 1 && $lookup() === $rewrite, 'Rollback preview changed a redirect.');
    $check($redirects->run($manifest, 'rollback', $storeId, $prefix, false) === 1 && !$lookup(), 'Redirect rollback failed.');
    $check($redirects->run($manifest, 'rollback', $storeId, $prefix, false) === 0, 'Repeat rollback was not a no-op.');
    echo "Magento 301 preview, apply, repeat, collision and rollback passed.\n";
} finally {
    $db->rollBack();
    foreach (['input.csv', 'export.csv', 'copy.csv', 'redirects.csv', 'conflict.csv'] as $file) {
        if (is_file($dir . '/' . $file)) {
            unlink($dir . '/' . $file);
        }
    }
    rmdir($dir);
}
