<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Adminhtml\Assistant;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use ThirdParty\BlogArticle\Model\Editorial\Assistant;

class Suggest extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'ThirdParty_BlogArticle::assistant';

    public function __construct(Action\Context $context, private JsonFactory $json, private Assistant $assistant)
    {
        parent::__construct($context);
    }

    protected function _isAllowed()
    {
        return parent::_isAllowed()
            && $this->_authorization->isAllowed('ThirdParty_BlogArticle::posts')
            && $this->_authorization->isAllowed('Magento_Catalog::products');
    }

    public function execute()
    {
        $result = $this->json->create()->setHeader('Cache-Control', 'no-store', true);
        try {
            return $result->setData(['text' => $this->assistant->suggest((array) $this->getRequest()->getPostValue())]);
        } catch (\InvalidArgumentException|\Magento\Framework\Exception\LocalizedException $error) {
            $result->setHttpResponseCode(422);
        } catch (\Throwable $error) {
            // The provider response and request may contain private draft text or credentials.
            $result->setHttpResponseCode(502);
        }
        return $result->setData(['error' => true]);
    }
}
