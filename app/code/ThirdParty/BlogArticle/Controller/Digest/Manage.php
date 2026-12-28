<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Digest;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\View\Element\TemplateFactory;
use ThirdParty\BlogArticle\Model\Digest\Policy;

/** A mail scanner's GET never changes consent. Avoid third-party resources on bearer-link pages. */
class Manage implements HttpGetActionInterface
{
    public function __construct(
        private RequestInterface $request,
        private FormKey $formKey,
        private RawFactory $results,
        private TemplateFactory $templates
    ) {
    }

    public function execute(): Raw
    {
        $result = $this->results->create();
        $result->setHeader('Content-Type', 'text/html; charset=UTF-8', true)
            ->setHeader('Cache-Control', 'private, no-store, max-age=0', true)
            ->setHeader('Referrer-Policy', 'no-referrer', true)
            ->setHeader('X-Robots-Tag', 'noindex, nofollow', true)
            ->setHeader('X-Frame-Options', 'DENY', true);
        $choice = $this->request->getParam('choice');
        $token = $this->request->getParam('token');
        if (!is_string($choice) || !is_string($token) || !Policy::validAction($choice, $token)) {
            return $result->setHttpResponseCode(404)->setContents('');
        }
        $block = $this->templates->create();
        $block->setTemplate('ThirdParty_BlogArticle::digest/manage.phtml')
            ->setData('choice', $choice)->setData('token', $token)
            ->setData('form_key', $this->formKey->getFormKey());
        return $result->setContents($block->toHtml());
    }
}
