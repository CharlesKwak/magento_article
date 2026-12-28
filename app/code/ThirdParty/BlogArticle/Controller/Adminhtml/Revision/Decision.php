<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Adminhtml\Revision;

use Magento\Backend\App\Action;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use ThirdParty\BlogArticle\Model\Revision\Workflow;

class Decision extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'ThirdParty_BlogArticle::approve_revisions';

    public function __construct(
        Action\Context $context,
        private Workflow $workflow,
        private Session $authSession
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed()
    {
        return parent::_isAllowed()
            && $this->_authorization->isAllowed('ThirdParty_BlogArticle::revisions')
            && $this->_authorization->isAllowed('Magento_Catalog::products');
    }

    public function execute()
    {
        $input = (array) $this->getRequest()->getPostValue();
        $postId = (int) ($input['post_id'] ?? 0);
        $id = (int) ($input['revision_id'] ?? 0);
        $actor = (int) $this->authSession->getUser()->getId();
        try {
            if (($input['decision'] ?? '') === 'cancel') {
                $this->workflow->cancel($postId, $id, $actor);
                $this->messageManager->addSuccessMessage(__('Revision cancelled.'));
            } elseif (($input['decision'] ?? '') === 'approve') {
                $when = trim((string) ($input['publish_at'] ?? ''));
                $this->workflow->approve($postId, $id, $actor, $when);
                $this->messageManager->addSuccessMessage($when === '' ? __('Revision published.') : __('Revision scheduled.'));
            } else {
                throw new LocalizedException(__('Choose a revision action.'));
            }
        } catch (LocalizedException $error) {
            $this->messageManager->addErrorMessage($error->getMessage());
        } catch (\Throwable $error) {
            $this->messageManager->addExceptionMessage($error, __('Could not apply the revision.'));
        }
        return $this->resultRedirectFactory->create()->setPath('blogarticle/revision/index', [
            'post_id' => $postId, 'revision_id' => $id
        ]);
    }
}
