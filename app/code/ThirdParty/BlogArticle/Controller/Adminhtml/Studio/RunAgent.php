<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Adminhtml\Studio;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use ThirdParty\BlogArticle\Model\Editorial\Studio\StudioOrchestrator;

/**
 * Admin AJAX endpoint to execute an AI Studio agent stage action.
 */
class RunAgent extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'ThirdParty_BlogArticle::assistant';

    public function __construct(
        Action\Context $context,
        private JsonFactory $jsonFactory,
        private StudioOrchestrator $orchestrator
    ) {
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
        $result = $this->jsonFactory->create()->setHeader('Cache-Control', 'no-store', true);

        try {
            $payload = $this->orchestrator->run((array) $this->getRequest()->getPostValue());
            return $result->setData(['ok' => true] + $payload);
        } catch (\InvalidArgumentException|LocalizedException $error) {
            $result->setHttpResponseCode(422);
            return $result->setData([
                'ok' => false,
                'error' => $error->getMessage(),
            ]);
        } catch (\Throwable) {
            // Never return raw provider responses, API keys, or stack traces.
            $result->setHttpResponseCode(502);
            return $result->setData([
                'ok' => false,
                'error' => 'AI Studio agent request failed. Check the AI provider configuration.',
            ]);
        }
    }
}
