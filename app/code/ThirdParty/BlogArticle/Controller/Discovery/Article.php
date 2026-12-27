<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Discovery;

use Magento\Framework\Controller\Result\Raw;

class Article extends AbstractDiscovery
{
    public function execute(): Raw
    {
        if (!$this->toolsEnabled() || !($post = $this->requestedArticle())) {
            return $this->notFound();
        }
        unset($post['summary']);
        return $this->json($post);
    }
}
