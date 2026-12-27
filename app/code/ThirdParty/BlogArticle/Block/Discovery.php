<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Block;

use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use ThirdParty\BlogArticle\Block\Post\View;
use ThirdParty\BlogArticle\Model\Config;
use ThirdParty\BlogArticle\Model\Discovery\Links;

class Discovery extends Template
{
    public function __construct(
        Context $context,
        private Config $config,
        private Links $links,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getDiscoveryLinks(): Links
    {
        return $this->links;
    }

    public function showFeeds(): bool
    {
        return $this->config->isDiscoveryFeedsEnabled() && $this->isPublicPage();
    }

    public function showTools(): bool
    {
        return $this->config->isWebMcpEnabled() && $this->isPublicPage();
    }

    public function getArticleId(): ?int
    {
        $view = $this->getLayout()->getBlock('blog.post.view');
        if (!$view instanceof View || !$view->isIndexable()) {
            return null;
        }
        $id = (int) $view->getPost()->getId();
        return $id > 0 ? $id : null;
    }

    private function isPublicPage(): bool
    {
        if ($this->getRequest()->getParam('preview') !== null) {
            return false;
        }
        return $this->getLayout()->getBlock('blog.article') instanceof Article || $this->getArticleId() !== null;
    }
}
