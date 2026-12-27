<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model;

use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\Model\AbstractModel;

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
        $text = trim((string) $this->getExcerpt());
        if ($text === '') {
            $text = (string) $this->getContent();
        }
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        return mb_substr($text, 0, 200, 'UTF-8');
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
