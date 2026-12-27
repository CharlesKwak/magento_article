<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\Health\Report;

class Health extends Template
{
    public function __construct(
        Template\Context $context,
        private StoreManagerInterface $stores,
        private Report $report,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getReport(): array
    {
        $options = [];
        foreach ($this->stores->getStores() as $store) {
            if ($store->isActive()) {
                $options[(int) $store->getId()] = $store->getName() . ' (' . $store->getCode() . ')';
            }
        }
        if (!$options) {
            return [];
        }
        $request = $this->getRequest();
        $storeId = (int) $request->getParam('store_id');
        $storeId = isset($options[$storeId]) ? $storeId : array_key_first($options);
        $days = (int) $request->getParam('days', 180);
        $days = in_array($days, [30, 90, 180, 365], true) ? $days : 180;
        $sku = $request->getParam('sku', '');
        $sku = is_string($sku) ? mb_substr(trim($sku), 0, 64) : '';
        $data = $this->report->page($storeId, (int) $request->getParam('p', 1), $days, $sku);
        return $data + compact('options', 'storeId', 'days', 'sku');
    }

    public function editLink(int $id): string
    {
        return $this->_authorization->isAllowed('ThirdParty_BlogArticle::posts')
            ? $this->getUrl('blogarticle/post/edit', ['post_id' => $id])
            : '';
    }
}
