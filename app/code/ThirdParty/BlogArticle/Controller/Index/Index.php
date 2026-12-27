<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Index;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\View\Result\PageFactory;

class Index extends Action implements HttpGetActionInterface
{
    public function __construct(Context $context, private PageFactory $resultPageFactory)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        // The list block owns the title, metadata and active filter labels.
        return $this->resultPageFactory->create();
    }
}
