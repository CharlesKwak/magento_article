<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Block;

use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\View\Element\Template\Context;
use Magento\Search\Model\QueryFactory;
use Magento\Store\Model\ScopeInterface;
use ThirdParty\BlogArticle\Model\Analytics\SearchActivity;
use ThirdParty\BlogArticle\Model\Discovery\PublicArticles;
use ThirdParty\BlogArticle\Model\Post;

class GuideResults extends Analytics implements IdentityInterface
{
    public function __construct(
        Context $context,
        private QueryFactory $queries,
        private PublicArticles $articles,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function guides(): array
    {
        return array_slice($this->articles->search((string) $this->queries->get()->getQueryText()), 0, 2);
    }

    public function trackingId(): int
    {
        $q = $this->queries->get();
        return $this->_scopeConfig->isSetFlag('blogarticle/analytics/enabled', ScopeInterface::SCOPE_STORE)
            && SearchActivity::safeTerm((string) $q->getQueryText()) ? (int) $q->getId() : 0;
    }

    public function getIdentities(): array
    {
        return [Post::CACHE_TAG];
    }
}
