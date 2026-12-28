<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\UrlInterface;
use ThirdParty\BlogArticle\Model\Analytics\SearchActivity;
use ThirdParty\BlogArticle\Model\Analytics\Trends;

class Insights extends Template
{
    public function __construct(
        Context $context,
        private SearchActivity $search,
        private Trends $trends,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function blogBase(): string
    {
        $id = $this->getParentBlock()->getReportStoreId();
        return $id ? rtrim($this->_storeManager->getStore($id)->getBaseUrl(UrlInterface::URL_TYPE_LINK), '/') . '/blog/' : '';
    }

    public function report(): array
    {
        $parent = $this->getParentBlock();
        $id = $parent->getReportStoreId();
        $days = $parent->getReportDays();
        return [
            'rows' => $this->trends->articles($id, $days),
            'gaps' => $this->search->gaps($id, $days),
            'canEdit' => $this->_authorization->isAllowed('ThirdParty_BlogArticle::posts')
        ];
    }
}
