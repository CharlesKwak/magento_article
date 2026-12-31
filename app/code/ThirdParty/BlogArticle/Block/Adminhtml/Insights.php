<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\UrlInterface;
use ThirdParty\BlogArticle\Model\Analytics\ReviewPriorities;
use ThirdParty\BlogArticle\Model\Analytics\SearchActivity;
use ThirdParty\BlogArticle\Model\Analytics\Trends;

class Insights extends Template
{
    public function __construct(
        Context $context,
        private SearchActivity $search,
        private Trends $trends,
        private ReviewPriorities $priorities,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function blogBase(): string
    {
        $id = $this->getParentBlock()->getReportStoreId();
        return $id ? rtrim($this->_storeManager->getStore($id)->getBaseUrl(UrlInterface::URL_TYPE_LINK), '/') . '/blog/' : '';
    }

    public function canReviewPriorities(): bool
    {
        return $this->_authorization->isAllowed('ThirdParty_BlogArticle::analytics')
            && $this->_authorization->isAllowed('ThirdParty_BlogArticle::health')
            && $this->_authorization->isAllowed('Magento_Catalog::products');
    }

    public function report(): array
    {
        $parent = $this->getParentBlock();
        $id = $parent->getReportStoreId();
        $days = $parent->getReportDays();
        $rows = $this->trends->articles($id, $days);
        $data = [
            'rows' => $rows,
            'gaps' => $this->search->gaps($id, $days),
            'canEdit' => $this->_authorization->isAllowed('ThirdParty_BlogArticle::posts')
        ];
        if ($this->canReviewPriorities()) {
            try {
                $data['priorities'] = $this->priorities->forTrends($id, $rows);
            } catch (\Throwable $error) {
                $this->_logger->warning('Editorial priority checks unavailable', ['exception' => $error]);
                $data['priorities'] = null;
            }
        }
        return $data;
    }
}
