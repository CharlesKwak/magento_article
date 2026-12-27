<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Block\Post;

use Magento\Catalog\Block\Product\AbstractProduct;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Pricing\Price\FinalPrice;
use Magento\Framework\Pricing\Render;

/** Use catalog rendering so tax, currency, customer group and price rules stay in Magento. */
class Products extends AbstractProduct
{
    public function canAddDirectly(Product $product): bool
    {
        return !$this->getParentBlock()->isPreviewMode()
            && $product->getTypeId() === Type::TYPE_SIMPLE
            && !$product->getHasOptions()
            && !$product->getRequiredOptions()
            && $product->isSaleable()
            && $product->getTypeInstance()->isPossibleBuyFromList($product);
    }

    public function getCardPrice(Product $product, bool $comparison = false): string
    {
        return $this->getProductPriceHtml(
            $product,
            FinalPrice::PRICE_CODE,
            Render::ZONE_ITEM_LIST,
            [
                'include_container' => true,
                'display_minimal_price' => true,
                'list_category_page' => true,
                'id_suffix' => $comparison ? 'blog-compare-' : 'blog-card-',
            ]
        );
    }
}
