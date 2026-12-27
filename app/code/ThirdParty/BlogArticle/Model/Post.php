<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model;

use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\Model\AbstractModel;
use ThirdParty\BlogArticle\Model\Discovery\ArticleText;

class Post extends AbstractModel implements IdentityInterface
{
    public const CACHE_TAG = 'blogarticle_post';

    protected $_cacheTag = self::CACHE_TAG;

    public function getSeoDescription(): string
    {
        $description = trim((string) $this->getMetaDescription());
        if ($description !== '') {
            return $description;
        }
        $excerpt = ArticleText::plainText((string) $this->getExcerpt(), 200);
        return $excerpt !== '' ? $excerpt : ArticleText::plainText((string) $this->getContent(), 200);
    }

    protected function _construct()
    {
        $this->_init(\ThirdParty\BlogArticle\Model\ResourceModel\Post::class);
    }

    /**
     * {@inheritdoc}
     */
    public function getIdentities()
    {
        $tags = [self::CACHE_TAG, self::CACHE_TAG . '_' . $this->getId()];
        if ($this->getCategoryId()) {
            $tags[] = 'blogarticle_category_' . (int) $this->getCategoryId();
        }
        return $tags;
    }
}
