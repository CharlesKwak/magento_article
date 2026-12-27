<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Observer\Analytics;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use ThirdParty\BlogArticle\Model\Analytics\Attribution;

class CartAdded implements ObserverInterface
{
    public function __construct(private Attribution $attribution)
    {
    }

    public function execute(Observer $observer): void
    {
        try {
            $event = $observer->getEvent();
            $post = $event->getRequest()->getParam('blog_post_id', 0);
            $post = filter_var($post, FILTER_VALIDATE_INT);
            if ($post !== false && $post >= 0) {
                $this->attribution->added((int) $event->getProduct()->getId(), $post);
            }
        } catch (\Throwable) {
            // Analytics must not interfere with adding a product to the cart.
        }
    }
}
