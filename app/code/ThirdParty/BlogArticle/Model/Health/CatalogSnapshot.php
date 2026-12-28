<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Health;

use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\CatalogInventory\Model\ResourceModel\Stock\Status as StockIndex;
use Magento\Store\Model\StoreManagerInterface;

/** Read products in batches, including disabled rows so the report can distinguish missing links. */
class CatalogSnapshot
{
    public function __construct(
        private CollectionFactory $products,
        private StoreManagerInterface $stores,
        private Visibility $visibility,
        private StockIndex $stock
    ) {
    }

    public function load(array $ids, int $storeId): array
    {
        if (!$ids || $storeId < 1) {
            return [];
        }
        $store = $this->stores->getStore($storeId);
        $websiteId = (int) $store->getWebsiteId();
        $collection = $this->products->create();
        $collection->setStoreId($storeId)
            ->addIdFilter($ids)
            ->addAttributeToSelect(['name', 'status', 'visibility', 'price'])
            ->addWebsiteNamesToResult();
        $this->stock->addStockDataToCollection($collection, false);
        // The frontend inventory plugin must not add a second stock_status_index join.
        $collection->setFlag('has_stock_status_filter', true);
        $catalog = [];
        foreach ($ids as $id) {
            $catalog[$id] = ['id' => (int) $id, 'problem' => 'missing'];
        }
        $visible = $this->visibility->getVisibleInCatalogIds();
        foreach ($collection as $product) {
            $id = (int) $product->getId();
            $problem = match (true) {
                (int) $product->getStatus() !== Status::STATUS_ENABLED => 'disabled',
                !in_array($websiteId, array_map('intval', (array) $product->getData('website_ids')), true) => 'website',
                !in_array((int) $product->getVisibility(), $visible, true) => 'visibility',
                $product->getData('is_salable') === null => 'unknown',
                !(bool) $product->getData('is_salable') => 'stock',
                default => null
            };
            $catalog[$id] = [
                'id' => $id, 'name' => (string) $product->getName(),
                'sku' => (string) $product->getSku(), 'problem' => $problem
            ];
        }
        // Use the guest price index for the chosen website, independently of the Admin session.
        $priced = $this->products->create();
        $priced->setStoreId($storeId)->addIdFilter($ids)->addPriceData(0, $websiteId);
        foreach ($priced as $product) {
            $id = (int) $product->getId();
            if ($product->getTypeId() === 'simple' && is_numeric($product->getData('final_price'))) {
                $catalog[$id]['price'] = (float) $product->getData('final_price');
                $catalog[$id]['currency'] = (string) $store->getBaseCurrencyCode();
            }
        }
        return $catalog;
    }
}
