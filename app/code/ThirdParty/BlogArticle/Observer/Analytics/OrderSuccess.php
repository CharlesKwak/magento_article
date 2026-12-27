<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Observer\Analytics;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use ThirdParty\BlogArticle\Model\Analytics\Attribution;

class OrderSuccess implements ObserverInterface
{
    public function __construct(private Attribution $attribution)
    {
    }

    public function execute(Observer $observer): void
    {
        try {
            $order = $observer->getEvent()->getOrder();
            if (!$order || !$order->getId() || $order->isCanceled()) {
                return;
            }
            $products = [];
            foreach ($order->getAllVisibleItems() as $item) {
                $products[] = (int) $item->getProductId();
            }
            $this->attribution->ordered((int) $order->getStoreId(), (int) $order->getQuoteId(), $products);
        } catch (\Throwable) {
            // A missing tracking table or unavailable session must not break checkout.
        }
    }
}
