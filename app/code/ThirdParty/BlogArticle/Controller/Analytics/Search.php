<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Analytics;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use ThirdParty\BlogArticle\Model\Analytics\SearchActivity;

class Search implements HttpPostActionInterface
{
    public function __construct(
        private RequestInterface $request,
        private RawFactory $results,
        private Validator $validator,
        private SearchActivity $activity
    ) {
    }

    public function execute()
    {
        $result = $this->results->create()->setHeader('Cache-Control', 'no-store', true)->setContents('');
        if (!is_string($this->request->getParam('form_key')) || !$this->validator->validate($this->request)) {
            return $result->setHttpResponseCode(403);
        }
        $id = filter_var($this->request->getParam('query_id'), FILTER_VALIDATE_INT);
        $event = $this->request->getParam('event');
        if (!$id || $id < 1 || !in_array($event, ['view', 'guide', 'product'], true)) {
            return $result->setHttpResponseCode(400);
        }
        try {
            $this->activity->observe($id, $event);
        } catch (\Throwable) {
            // Search must remain available during reporting maintenance.
        }
        return $result->setHttpResponseCode(204);
    }
}
