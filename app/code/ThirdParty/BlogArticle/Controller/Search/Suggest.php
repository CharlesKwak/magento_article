<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Search;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use ThirdParty\BlogArticle\Model\SearchSuggest;

class Suggest implements HttpGetActionInterface
{
    public function __construct(
        private RequestInterface $request,
        private JsonFactory $jsonFactory,
        private SearchSuggest $suggest
    ) {
    }

    public function execute(): Json
    {
        $query = $this->request->getParam('q', '');
        $items = is_string($query) ? $this->suggest->suggest($query) : [];
        return $this->jsonFactory->create()
            ->setHeader('Cache-Control', 'no-store', true)
            ->setData(['items' => $items]);
    }
}
