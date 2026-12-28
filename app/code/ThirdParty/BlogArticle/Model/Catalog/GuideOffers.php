<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Catalog;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/** Only merchant-configured directional links can supply offers. Never infer product compatibility. */
class GuideOffers
{
    public function __construct(private ScopeConfigInterface $config, private StorefrontProducts $catalog)
    {
    }

    public static function direct(Product $product): bool
    {
        return $product->getTypeId() === Type::TYPE_SIMPLE
            && !$product->getHasOptions()
            && !$product->getRequiredOptions()
            && $product->isSaleable()
            && $product->getTypeInstance()->isPossibleBuyFromList($product);
    }

    public function enabled(string $feature, int $store): bool
    {
        return $this->config->isSetFlag('blogarticle/shopping/' . $feature, ScopeInterface::SCOPE_STORE, $store);
    }

    /** @param array<int, Product> $sources Authorized article products in article order. */
    public function resolve(array $sources, int $store): array
    {
        $ids = $candidates = $offers = [];
        foreach (array_slice($sources, 0, 8, true) as $id => $source) {
            $role = $source->isSaleable() ? 'extras' : 'substitutes';
            if (!$this->enabled($role, $store)) {
                continue;
            }
            $links = $role === 'extras' ? $source->getCrossSellProductCollection() : $source->getUpSellProductCollection();
            foreach ($links->setPositionOrder()->setPageSize(8) as $link) {
                $target = (int) $link->getId();
                if ($target > 0 && !isset($sources[$target])) {
                    $ids[$target] = $target;
                    $candidates[$id][$target] = $role;
                }
            }
        }
        $visible = $this->catalog->load(array_values($ids), $store);
        foreach ($candidates as $source => $targets) {
            $count = 0;
            foreach ($targets as $target => $role) {
                if (isset($offers[$target]) || !isset($visible[$target]) || !$visible[$target]->isSaleable()) {
                    continue;
                }
                $offers[$target] = ['source' => $source, 'role' => $role, 'product' => $visible[$target]];
                if (++$count === 2) {
                    break;
                }
            }
        }
        // Include rejected candidates so a stock, visibility or website change invalidates the page.
        return ['offers' => $offers, 'ids' => array_values($ids)];
    }
}
