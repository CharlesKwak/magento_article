<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Adminhtml\Revision;

use Magento\Backend\App\Action;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use ThirdParty\BlogArticle\Model\FeaturedImageUploader;
use ThirdParty\BlogArticle\Model\Revision\Workflow;

class Draft extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'ThirdParty_BlogArticle::revisions';

    public function __construct(
        Action\Context $context,
        private Workflow $workflow,
        private Session $authSession,
        private FeaturedImageUploader $images
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed()
    {
        return parent::_isAllowed() && $this->_authorization->isAllowed('Magento_Catalog::products');
    }

    public function execute()
    {
        $input = (array) $this->getRequest()->getPostValue();
        $postId = (int) ($input['post_id'] ?? 0);
        $params = ['post_id' => $postId, 'revision_id' => (int) ($input['source_revision'] ?? 0)];
        try {
            if (isset($input['revision_from_editor'])) {
                if (!$this->_authorization->isAllowed('ThirdParty_BlogArticle::posts')) {
                    throw new LocalizedException(__('Only post editors can submit this form.'));
                }
                $uploaded = $this->images->upload('featured_image_file');
                if ($uploaded) {
                    $input['featured_image'] = $uploaded;
                }
                $input['tag_ids'] ??= [];
            }
            $params['revision_id'] = $this->workflow->draft(
                $postId,
                (string) ($input['base_hash'] ?? ''),
                $input,
                (int) $this->authSession->getUser()->getId()
            );
            $this->messageManager->addSuccessMessage(__('Revision saved. The live post has not changed.'));
        } catch (LocalizedException $error) {
            $this->messageManager->addErrorMessage($error->getMessage());
        } catch (\Throwable $error) {
            $this->messageManager->addExceptionMessage($error, __('Could not save the revision.'));
        }
        return $this->resultRedirectFactory->create()->setPath('blogarticle/revision/index', $params);
    }
}
