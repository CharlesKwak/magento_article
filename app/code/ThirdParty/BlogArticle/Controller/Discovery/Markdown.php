<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Discovery;

use Magento\Framework\Controller\Result\Raw;

class Markdown extends AbstractDiscovery
{
    public function execute(): Raw
    {
        if (!$this->feedsEnabled() || !($post = $this->requestedArticle())) {
            return $this->notFound();
        }
        $result = $this->response($this->documents->markdown($post), 'text/markdown');
        $result->setHeader('Link', '<' . $post['url'] . '>; rel="canonical"', true);
        return $result;
    }
}
