<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Cron;

use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\Digest\Subscriptions;

class SendWeeklyDigest
{
    public function __construct(private StoreManagerInterface $stores, private Subscriptions $subscriptions)
    {
    }

    public function execute(): void
    {
        $this->subscriptions->prune();
        foreach ($this->stores->getStores() as $store) {
            $this->subscriptions->dispatch((int) $store->getId());
        }
    }
}
