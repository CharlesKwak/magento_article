<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Discovery;

use Magento\Framework\Controller\Result\Raw;

class Search extends AbstractDiscovery
{
    public function execute(): Raw
    {
        if (!$this->toolsEnabled()) {
            return $this->notFound();
        }
        $query = $this->request->getParam('q', '');
        return $this->json(['items' => is_string($query) ? $this->articles->search($query) : []]);
    }
}
