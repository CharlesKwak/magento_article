<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Discovery;

use Magento\Framework\Controller\Result\Raw;

class Feed extends AbstractDiscovery
{
    public function execute(): Raw
    {
        if (!$this->feedsEnabled()) {
            return $this->notFound();
        }
        return $this->json($this->documents->feed($this->articles->latest()), 'application/feed+json');
    }
}
