<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model;

use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\ResourceModel\Post\CollectionFactory;

class SearchSuggest
{
    public function __construct(
        private CollectionFactory $collectionFactory,
        private PostFilter $filter,
        private StoreManagerInterface $storeManager,
        private UrlInterface $url,
        private Config $config
    ) {
    }

    /** @return array<int, array{title:string,url:string}> */
    public function suggest(string $query, int $limit = 8): array
    {
        $query = mb_substr(trim($query), 0, 64, 'UTF-8');
        if (mb_strlen($query, 'UTF-8') < 2 || !$this->config->isAutocompleteEnabled()) {
            return [];
        }

        $posts = $this->collectionFactory->create();
        $this->filter->applyActiveOnly($posts);
        $this->filter->applyPublishedOnly($posts);
        $this->filter->applyStoreId($posts, (int) $this->storeManager->getStore()->getId());
        $this->filter->applyTitleSearch($posts, $query);
        $this->filter->applyDefaultSort($posts);
        $posts->addFieldToSelect(['title', 'url_key']);
        $posts->setPageSize(max(1, min(10, $limit)));

        $items = [];
        foreach ($posts as $post) {
            $key = (string) $post->getUrlKey();
            $items[] = [
                'title' => (string) $post->getTitle(),
                'url' => $key !== ''
                    ? $this->url->getUrl('', ['_direct' => 'blog/' . $key, '_nosid' => true])
                    : $this->url->getUrl('blog/post/view', ['id' => (int) $post->getId(), '_nosid' => true]),
            ];
        }
        return $items;
    }
}
