<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Shopping;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use ThirdParty\BlogArticle\Model\Catalog\GuideCart;

class Add implements HttpPostActionInterface
{
    public function __construct(
        private RequestInterface $request,
        private JsonFactory $json,
        private Validator $validator,
        private GuideCart $cart
    ) {
    }

    public function execute(): Json
    {
        $result = $this->json->create();
        $result->setHeader('Cache-Control', 'no-store', true);
        if (!is_string($this->request->getParam('form_key')) || !$this->validator->validate($this->request)
            || $this->request->getParam('preview') !== null) {
            return $result->setHttpResponseCode(403)->setData(['added' => false]);
        }
        $ids = [];
        foreach (['post_id', 'source_id', 'product_id'] as $field) {
            $id = filter_var($this->request->getParam($field), FILTER_VALIDATE_INT);
            if (!$id || $id < 1) {
                return $result->setHttpResponseCode(400)->setData(['added' => false]);
            }
            $ids[] = $id;
        }
        $role = $this->request->getParam('role');
        if (!in_array($role, ['primary', 'extras', 'substitutes'], true)) {
            return $result->setHttpResponseCode(400)->setData(['added' => false]);
        }
        try {
            $credit = $this->request->getParam('credit') === '1';
            $added = $this->cart->add($ids[0], $ids[1], $ids[2], $role, $credit);
        } catch (\Magento\Framework\Exception\LocalizedException) {
            $added = false;
        } catch (\Throwable) {
            return $result->setHttpResponseCode(500)->setData(['added' => false]);
        }
        return $result->setData(['added' => $added]);
    }
}
