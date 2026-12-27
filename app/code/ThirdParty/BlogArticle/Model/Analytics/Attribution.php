<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Analytics;

use Magento\Checkout\Model\Session;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\Catalog\StorefrontProducts;
use ThirdParty\BlogArticle\Model\PostFactory;
use ThirdParty\BlogArticle\Model\PostProductLink;
use ThirdParty\BlogArticle\Model\PostVisibility;

class Attribution
{
    private const SESSION_KEY = 'blog_article_touches';
    private const REQUEST_KEY = 'blog_article_requests';

    public function __construct(
        private Consent $consent,
        private Session $session,
        private StoreManagerInterface $stores,
        private PostVisibility $visibility,
        private PostFactory $posts,
        private PostProductLink $links,
        private StorefrontProducts $products,
        private Counters $counters
    ) {
    }

    /** Browser reports cannot create a cart or an order event. */
    public function observe(int $post, int $product, string $event): void
    {
        if (!in_array($event, ['impression', 'click'], true) || !($window = $this->window())) {
            return;
        }
        $minute = intdiv(time(), 60);
        $rate = $this->session->getData(self::REQUEST_KEY);
        $count = ($rate['minute'] ?? null) === $minute ? (int) $rate['count'] : 0;
        if ($count >= 120) {
            return;
        }
        $this->session->setData(self::REQUEST_KEY, ['minute' => $minute, 'count' => $count + 1]);
        $this->credit($window, (int) $this->stores->getStore()->getId(), $post, $product, $event);
    }

    public function added(int $product, int $directPost): void
    {
        if (!($window = $this->window())) {
            return;
        }
        $store = (int) $this->stores->getStore()->getId();
        $post = $directPost ?: $window->clickedPost($store, $product);
        if ($post > 0 && $product > 0) {
            $this->credit($window, $store, $post, $product, 'cart', (int) $this->session->getQuoteId());
        }
    }

    /** Only visible order lines can receive credit, keeping a configurable parent as a single product. */
    public function ordered(int $store, int $quote, array $products): void
    {
        if ($store !== (int) $this->stores->getStore()->getId() || !($window = $this->window())) {
            return;
        }
        foreach (array_unique($products) as $product) {
            $post = $window->addedPost($store, $product, $quote);
            if ($post > 0) {
                $this->credit($window, $store, $post, $product, 'order', $quote);
            }
        }
    }

    private function window(): ?Window
    {
        if (!$this->consent->enabled()) {
            return null;
        }
        if (!$this->consent->allowed()) {
            $this->session->unsetData(self::SESSION_KEY);
            $this->session->unsetData(self::REQUEST_KEY);
            return null;
        }
        return new Window((array) $this->session->getData(self::SESSION_KEY), time());
    }

    private function credit(Window $window, int $store, int $post, int $product, string $event, int $quote = 0): void
    {
        if (min($store, $post, $product) <= 0) {
            return;
        }
        $model = $this->posts->create()->load($post);
        if (!$this->visibility->isVisible($model, false, $store)
            || !in_array($product, $this->links->getProductIdsForPost($post), true)
            || !isset($this->products->load([$product], $store)[$product])
        ) {
            return;
        }
        $changes = $window->record($store, $post, $product, $event, $quote);
        if ($changes) {
            $this->counters->increment($store, $post, $product, $changes);
        }
        $this->session->setData(self::SESSION_KEY, $window->state());
    }
}
