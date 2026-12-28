<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Digest;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Framework\Message\ManagerInterface;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\Digest\Subscriptions;

class Subscribe implements HttpPostActionInterface
{
    public function __construct(
        private Http $request,
        private Validator $validator,
        private StoreManagerInterface $stores,
        private RemoteAddress $remote,
        private Subscriptions $subscriptions,
        private ManagerInterface $messages,
        private RedirectFactory $redirects
    ) {
    }

    public function execute(): Redirect
    {
        $redirect = $this->redirects->create()->setPath('blog/index/index');
        $email = $this->request->getPostValue('email');
        $topic = filter_var($this->request->getPostValue('topic'), FILTER_VALIDATE_INT);
        if (!is_string($this->request->getParam('form_key')) || !$this->validator->validate($this->request)
            || !is_string($email) || !$topic || $topic < 1 || $this->request->getPostValue('consent') !== '1'
            || $this->request->getParam('preview') !== null
        ) {
            $this->messages->addErrorMessage(__('Refresh the page and check the topic, email and consent.'));
            return $redirect;
        }
        try {
            $this->subscriptions->request(
                (int) $this->stores->getStore()->getId(), $topic, $email, true, (string) $this->remote->getRemoteAddress()
            );
        } catch (\Throwable) {
            // Avoid disclosing contact details, duplicate subscriptions or transport failures.
        }
        $this->messages->addNoticeMessage(__('If your request is eligible, check your email for a confirmation link.'));
        return $redirect;
    }
}
