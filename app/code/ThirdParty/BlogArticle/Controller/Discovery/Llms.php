<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Discovery;

use Magento\Framework\Controller\Result\Raw;

class Llms extends AbstractDiscovery
{
    public function execute(): Raw
    {
        if (!$this->feedsEnabled()) {
            return $this->notFound();
        }
        return $this->response($this->documents->index($this->articles->latest()), 'text/plain');
    }
}
