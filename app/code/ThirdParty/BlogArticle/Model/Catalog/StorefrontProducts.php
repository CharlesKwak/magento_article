<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Catalog;

use Magento\Catalog\Model\Config;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Store\Model\StoreManagerInterface;

/** Apply store, website, catalog visibility and price scope before rendering any card. */
class StorefrontProducts
{
    public function __construct(
        private CollectionFactory $collections,
        private StoreManagerInterface $stores,
        private Config $catalog,
        private Visibility $visibility
    ) {
    }

    /** @return array<int,Product> Products keyed by ID. */
    public function load(array $productIds, int $storeId): array
    {
        $ids = array_flip(array_filter($productIds, static fn ($id) => is_int($id) && $id > 0));
        if (!$ids || $storeId <= 0) {
            return [];
        }
        $websiteId = (int) $this->stores->getStore($storeId)->getWebsiteId();
        if ($websiteId <= 0) {
            return [];
        }
        $visible = $this->visibility->getVisibleInCatalogIds();
        $products = $this->collections->create();
        $products->addStoreFilter($storeId)
            ->addWebsiteFilter([$websiteId])
            ->addIdFilter(array_keys($ids))
            ->addAttributeToSelect(array_merge(
                $this->catalog->getProductAttributes(),
                ['status', 'visibility', 'name', 'small_image', 'url_key']
            ))
            ->addAttributeToFilter('status', Status::STATUS_ENABLED)
            ->addAttributeToFilter('visibility', ['in' => $visible])
            ->addMinimalPrice()
            ->addFinalPrice()
            ->addTaxPercents()
            ->addUrlRewrite();

        $items = [];
        foreach ($products as $product) {
            $id = (int) $product->getId();
            if ((int) $product->getStatus() === Status::STATUS_ENABLED
                && in_array((int) $product->getVisibility(), $visible, true)
                && isset($ids[$id])
            ) {
                $items[$id] = $product;
            }
        }
        return $items;
    }
}
