<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Adminhtml\Analytics;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use ThirdParty\BlogArticle\Model\Analytics\SearchActivity;

class Brief extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'ThirdParty_BlogArticle::analytics';

    public function __construct(
        Action\Context $context,
        private SearchActivity $activity,
        private DataPersistorInterface $persistor
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed()
    {
        return parent::_isAllowed() && $this->_authorization->isAllowed('ThirdParty_BlogArticle::posts');
    }

    public function execute()
    {
        $request = $this->getRequest();
        $store = (int) $request->getParam('store_id');
        $id = (int) $request->getParam('query_id');
        foreach ($this->activity->gaps($store, (int) $request->getParam('days')) as $gap) {
            if ($id === (int) $gap['query_id']) {
                if ($this->persistor->get('blogarticle_post')) {
                    $this->messageManager->addWarningMessage(__('Finish the pending post edits before opening a new brief.'));
                    break;
                }
                $this->persistor->set('blogarticle_post', [
                    'title' => $gap['query_text'], 'store_id' => $store, 'is_active' => 0
                ]);
                return $this->resultRedirectFactory->create()->setPath('blogarticle/post/new');
            }
        }
        return $this->resultRedirectFactory->create()->setPath('blogarticle/analytics/index', ['store_id' => $store]);
    }
}
