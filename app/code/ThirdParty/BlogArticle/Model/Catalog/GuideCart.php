<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Catalog;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Checkout\Model\AddProductToCart;
use Magento\Checkout\Model\Cart;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\Analytics\Attribution;
use ThirdParty\BlogArticle\Model\PostFactory;
use ThirdParty\BlogArticle\Model\PostProductLink;
use ThirdParty\BlogArticle\Model\PostVisibility;

/** One explicit item per request keeps Magento quote saves and failures independent. */
class GuideCart
{
    public function __construct(
        private StoreManagerInterface $stores,
        private PostFactory $posts,
        private PostVisibility $visibility,
        private PostProductLink $links,
        private StorefrontProducts $catalog,
        private GuideOffers $offers,
        private ProductRepositoryInterface $products,
        private AddProductToCart $add,
        private Cart $cart,
        private Attribution $attribution
    ) {
    }

    public function add(int $post, int $source, int $target, string $role, bool $credit = false): bool
    {
        $store = (int) $this->stores->getStore()->getId();
        if (min($store, $post, $source, $target) < 1 || !$this->offers->enabled('selection', $store)
            || !$this->visibility->isVisible($this->posts->create()->load($post), false, $store)) {
            return false;
        }
        $ids = $this->links->getProductIdsForPost($post);
        if (!in_array($source, $ids, true)) {
            return false;
        }
        $visible = $this->catalog->load($ids, $store);
        if (!isset($visible[$source])) {
            return false;
        }
        if ($source === $target) {
            if ($role !== 'primary') {
                return false;
            }
        } else {
            $ordered = array_replace(array_fill_keys($ids, null), $visible);
            $offer = $this->offers->resolve(array_filter($ordered), $store)['offers'][$target] ?? null;
            if (!$offer || $offer['source'] !== $source || $offer['role'] !== $role) {
                return false;
            }
        }
        $product = $this->products->getById($target, false, $store, true);
        if (!GuideOffers::direct($product)
            || !$this->add->execute($this->cart, $product, ['product' => $target, 'qty' => 1])) {
            return false;
        }
        if ($credit && $source === $target) {
            try {
                $this->attribution->added($target, $post);
            } catch (\Throwable) {
                // Never retry a persisted cart operation because of an analytics failure.
            }
        }
        return true;
    }
}
