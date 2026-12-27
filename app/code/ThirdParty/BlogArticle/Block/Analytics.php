<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Block;

use Magento\Framework\View\Element\Template;
use Magento\Store\Model\ScopeInterface;
use ThirdParty\BlogArticle\Block\Post\View;

/** Cached placement contains only public per-store metadata. Check consent at event time. */
class Analytics extends Template
{
    public function getArticleId(): ?int
    {
        $view = $this->getLayout()->getBlock('blog.post.view');
        if (!$view instanceof View || $this->getRequest()->getParam('preview') !== null
            || !$view->getPost() || $view->isPreviewMode()
        ) {
            return null;
        }
        return (int) $view->getPost()->getId() ?: null;
    }

    public function getWebsiteId(): int
    {
        return (int) $this->_storeManager->getStore()->getWebsiteId();
    }

    public function isCookieRestricted(): bool
    {
        return $this->_scopeConfig->isSetFlag('web/cookie/cookie_restriction', ScopeInterface::SCOPE_STORE);
    }

    public function isDataLayerEnabled(): bool
    {
        return $this->_scopeConfig->isSetFlag('blogarticle/analytics/datalayer_enabled', ScopeInterface::SCOPE_STORE);
    }
}
