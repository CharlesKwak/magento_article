<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Digest;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\Digest\Subscriptions;

class Change implements HttpPostActionInterface
{
    public function __construct(
        private Http $request,
        private Validator $validator,
        private StoreManagerInterface $stores,
        private Subscriptions $subscriptions,
        private ManagerInterface $messages,
        private RedirectFactory $redirects
    ) {
    }

    public function execute(): Redirect
    {
        $choice = $this->request->getPostValue('choice');
        $token = $this->request->getPostValue('token');
        $ok = is_string($this->request->getParam('form_key')) && $this->validator->validate($this->request)
            && is_string($choice) && is_string($token)
            && $this->subscriptions->change((int) $this->stores->getStore()->getId(), $choice, $token);
        if ($ok) {
            $this->messages->addSuccessMessage($choice === 'confirm'
                ? __('Your weekly topic subscription is confirmed.') : __('Your topic subscription was removed.'));
        } else {
            $this->messages->addErrorMessage(__('This subscription link is invalid, expired or already used.'));
        }
        return $this->redirects->create()->setPath('blog/index/index');
    }
}
