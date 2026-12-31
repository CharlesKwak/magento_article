<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Block\Post;

use Magento\Catalog\Block\Product\AbstractProduct;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Block\Product\Context;
use Magento\Framework\DataObject\IdentityInterface;
use ThirdParty\BlogArticle\Model\Catalog\GuideComparison;
use ThirdParty\BlogArticle\Model\Catalog\GuideOffers;
use Magento\Catalog\Pricing\Price\FinalPrice;
use Magento\Framework\Pricing\Render;

/** Use catalog rendering so tax, currency, customer group and price rules stay in Magento. */
class Products extends AbstractProduct implements IdentityInterface
{
    private array $candidateIds = [];

    public function __construct(
        Context $context,
        private GuideComparison $comparison,
        private GuideOffers $offers,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getGuide(array $items, bool $preview): array
    {
        $guide = ['rows' => [], 'matches' => [], 'criteria' => [], 'offers' => [], 'selection' => false];
        $store = (int) $this->_storeManager->getStore()->getId();
        $products = array_column($items, 'product', 'id');
        try {
            $guide = array_replace($guide, $this->comparison->describe(array_keys($products), $store));
        } catch (\Throwable $e) {
            $this->_logger->warning('Guide attributes unavailable', ['exception' => $e]);
        }
        try {
            $links = $this->offers->resolve($products, $store);
            $this->candidateIds = $links['ids'];
            $guide['offers'] = $links['offers'];
            $guide['selection'] = !$preview && $this->offers->enabled('selection', $store);
        } catch (\Throwable $e) {
            $this->_logger->warning('Guide offers unavailable', ['exception' => $e]);
        }
        return $guide;
    }

    /** Build page-local filter tokens without exposing attribute codes, rule values or private product IDs. */
    public function getFinder(array $items, array $criteria): array
    {
        $finder = ['labels' => [], 'tokens' => []];
        if (count($items) < 2 || !$criteria) {
            return $finder;
        }
        $products = array_column($items, 'product', 'id');
        $availability = [];
        foreach ($criteria as $rule) {
            foreach ($rule['products'] as $id) {
                $availability[$id] ??= isset($products[$id]) && $products[$id]->isSaleable();
                if (!$availability[$id]) {
                    continue;
                }
                // Repeated labels describe a single shopper need, even if multiple rules satisfy it.
                $token = array_search($rule['label'], $finder['labels'], true);
                if ($token === false) {
                    $token = count($finder['labels']);
                    $finder['labels'][] = $rule['label'];
                }
                $finder['tokens'][$id][$token] = $token;
            }
        }
        return $finder;
    }

    public function getIdentities(): array
    {
        return array_map(static fn (int $id): string => Product::CACHE_TAG . '_' . $id, $this->candidateIds);
    }

    public function canAddDirectly(Product $product): bool
    {
        return !$this->getParentBlock()->isPreviewMode() && GuideOffers::direct($product);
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
