<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Analytics;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use ThirdParty\BlogArticle\Model\Analytics\Attribution;

class Track implements HttpPostActionInterface
{
    public function __construct(
        private RequestInterface $request,
        private RawFactory $results,
        private Validator $validator,
        private Attribution $attribution
    ) {
    }

    public function execute(): Raw
    {
        $result = $this->results->create();
        $result->setHeader('Cache-Control', 'no-store', true);
        $result->setContents('');
        if (!is_string($this->request->getParam('form_key')) || !$this->validator->validate($this->request)) {
            return $result->setHttpResponseCode(403);
        }
        $post = filter_var($this->request->getParam('post_id'), FILTER_VALIDATE_INT);
        $product = filter_var($this->request->getParam('product_id'), FILTER_VALIDATE_INT);
        $event = $this->request->getParam('event');
        if (!$post || !$product || $post < 1 || $product < 1 || $this->request->getParam('preview') !== null
            || !in_array($event, ['impression', 'click'], true)
        ) {
            return $result->setHttpResponseCode(400);
        }
        try {
            $this->attribution->observe($post, $product, $event);
        } catch (\Throwable) {
            // Never reveal article, catalog or session details to a beacon.
        }
        return $result->setHttpResponseCode(204);
    }
}
