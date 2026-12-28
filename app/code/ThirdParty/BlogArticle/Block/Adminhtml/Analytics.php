<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Store\Model\ScopeInterface;
use ThirdParty\BlogArticle\Model\Analytics\Counters;

class Analytics extends Template
{
    public function __construct(Context $context, private Counters $counters, array $data = [])
    {
        parent::__construct($context, $data);
    }

    public function getReportStores(): array
    {
        $options = [];
        foreach ($this->_storeManager->getStores(false) as $store) {
            $options[(int) $store->getId()] = $store->getName() . ' (' . $store->getCode() . ')';
        }
        return $options;
    }

    public function getReportStoreId(): int
    {
        $options = $this->getReportStores();
        $requested = filter_var($this->getRequest()->getParam('store_id'), FILTER_VALIDATE_INT);
        return isset($options[$requested]) ? $requested : (int) array_key_first($options);
    }

    public function getReportDays(): int
    {
        $days = filter_var($this->getRequest()->getParam('days'), FILTER_VALIDATE_INT);
        return in_array($days, [7, 30, 90], true) ? $days : 30;
    }

    public function isTrackingEnabled(): bool
    {
        return $this->_scopeConfig->isSetFlag(
            'blogarticle/analytics/enabled',
            ScopeInterface::SCOPE_STORE,
            $this->getReportStoreId()
        );
    }

    public function getReportRows(): ?array
    {
        try {
            return $this->counters->report($this->getReportStoreId(), $this->getReportDays());
        } catch (\Throwable) {
            return null;
        }
    }

    public function editLink(int $id): string
    {
        return $id > 0 && $this->_authorization->isAllowed('ThirdParty_BlogArticle::posts')
            ? $this->getUrl('blogarticle/post/edit', ['post_id' => $id])
            : '';
    }
}
