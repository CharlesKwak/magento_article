<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Adminhtml\Post;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use ThirdParty\BlogArticle\Model\PostProductLink;

class ProductSearch extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'ThirdParty_BlogArticle::posts';

    public function __construct(
        Context $context,
        private CollectionFactory $products,
        private JsonFactory $jsonFactory
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed()
    {
        return parent::_isAllowed() && $this->_authorization->isAllowed('Magento_Catalog::products');
    }

    public function execute(): Json
    {
        $response = $this->jsonFactory->create()->setHeader('Cache-Control', 'no-store', true);
        $query = $this->getRequest()->getParam('q');
        $query = is_string($query) ? trim($query) : '';
        $storeId = filter_var($this->getRequest()->getParam('store_id', 0), FILTER_VALIDATE_INT);
        if ($storeId === false || $storeId < 0 || $query === '' || mb_strlen($query, 'UTF-8') > 100) {
            return $response->setData(['items' => []]);
        }

        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query) . '%';
        $products = $this->products->create();
        if ($storeId > 0) {
            $products->addStoreFilter($storeId);
        }
        $products->addAttributeToSelect(['name', 'sku', 'status'])
            ->addAttributeToFilter([
                ['attribute' => 'sku', 'like' => $like],
                ['attribute' => 'name', 'like' => $like],
            ])
            ->setOrder('sku', 'ASC')
            ->setPageSize(10);
        $items = [];
        foreach ($products as $product) {
            $sku = (string) $product->getSku();
            $items[] = [
                'name' => (string) $product->getName(),
                'sku' => $sku,
                'token' => PostProductLink::skuToken($sku),
                'enabled' => (int) $product->getStatus() === Status::STATUS_ENABLED,
            ];
        }
        return $response->setData(['items' => $items]);
    }
}
