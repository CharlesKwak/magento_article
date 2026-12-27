<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\Editorial\Settings;

class Assistant extends Template
{
    public function __construct(
        Template\Context $context,
        private Settings $settings,
        private StoreManagerInterface $stores,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function options(): array
    {
        $options = [];
        if ($this->_authorization->isAllowed('ThirdParty_BlogArticle::assistant')
            && $this->_authorization->isAllowed('Magento_Catalog::products')
            && $this->settings->enabled()
        ) {
            foreach ($this->stores->getStores() as $store) {
                if ($store->isActive()) {
                    $options[(int) $store->getId()] = $store->getCode();
                }
            }
        }
        return $options;
    }
}
