<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial;

use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\Config;
use ThirdParty\BlogArticle\Model\Discovery\ArticleText;
use ThirdParty\BlogArticle\Model\Discovery\RobotsPolicy;
use ThirdParty\BlogArticle\Model\Health\CatalogSnapshot;
use ThirdParty\BlogArticle\Model\PostFilter;
use ThirdParty\BlogArticle\Model\PostProductLink;
use ThirdParty\BlogArticle\Model\ResourceModel\Post\CollectionFactory;

class Assistant
{
    public function __construct(
        private Settings $settings,
        private Brief $brief,
        private CurlFactory $clients,
        private PostProductLink $links,
        private CatalogSnapshot $catalog,
        private StoreManagerInterface $stores,
        private CollectionFactory $posts,
        private PostFilter $filter,
        private Config $config
    ) {
    }

    public function suggest(array $form): string
    {
        if (!$this->settings->enabled() || ($form['confirm'] ?? '') !== '1') {
            throw new \InvalidArgumentException('Not enabled or confirmed.');
        }
        $input = $this->brief->input($form);
        $key = $this->settings->key();
        if ($key === '' || preg_match('/[\r\n]/', $key)) {
            throw new \RuntimeException('Check the server configuration.');
        }
        $storeId = filter_var($form['store_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$storeId || $storeId < 1 || !$this->stores->getStore($storeId)->isActive()) {
            throw new \InvalidArgumentException('Invalid store.');
        }
        $products = [];
        if (in_array($input['mode'], ['guide', 'review', 'products'], true) && $input['references'] !== '') {
            if (count(preg_split('/[\s,;]+/', $input['references'], -1, PREG_SPLIT_NO_EMPTY)) > 8) {
                throw new \InvalidArgumentException('Too many linked products.');
            }
            $ids = $this->links->resolveProductIds($input['references']);
            foreach ($this->catalog->load($ids, $storeId) as $item) {
                if ($item['problem'] !== null) {
                    throw new \InvalidArgumentException('Unavailable product.');
                }
                $products[] = array_intersect_key($item, array_flip(['name', 'sku', 'price', 'currency']));
            }
        }
        if (in_array($input['mode'], ['guide', 'products'], true) && !$products) {
            throw new \InvalidArgumentException('Choose at least one available product.');
        }
        $articles = $input['mode'] === 'links' ? $this->candidates($storeId, (int) ($form['post_id'] ?? 0)) : [];
        $payload = $this->brief->payload($this->settings->model(), $input, $products, $articles);
        $client = $this->clients->create();
        $client->setTimeout(45);
        $client->setOption(CURLOPT_CONNECTTIMEOUT, 5);
        $client->setOption(CURLOPT_FOLLOWLOCATION, false);
        $client->addHeader('Content-Type', 'application/json');
        $client->addHeader('Authorization', 'Bearer ' . $key);
        $client->post('https://api.openai.com/v1/responses', json_encode($payload, JSON_THROW_ON_ERROR));
        if ((int) $client->getStatus() !== 200) {
            throw new \RuntimeException('Editorial request failed.');
        }
        return $this->brief->read(json_decode($client->getBody(), true, 64, JSON_THROW_ON_ERROR));
    }

    private function candidates(int $storeId, int $exclude): array
    {
        if (!$this->config->allowsDiscovery($storeId)) {
            throw new \InvalidArgumentException('Discovery disabled for this store.');
        }
        $posts = $this->posts->create();
        $this->filter->applyActiveOnly($posts);
        $this->filter->applyPublishedOnly($posts);
        $this->filter->applyStoreId($posts, $storeId);
        $this->filter->applyDefaultSort($posts);
        $posts->addFieldToSelect(['post_id', 'title', 'url_key', 'meta_robots'])->setPageSize(25);
        $articles = [];
        foreach ($posts as $post) {
            if ((int) $post->getId() !== $exclude && $post->getUrlKey()
                && RobotsPolicy::allowsDiscovery($post->getData('meta_robots'))) {
                $articles[] = [
                    'title' => ArticleText::plainText((string) $post->getTitle(), 255),
                    'key' => (string) $post->getUrlKey()
                ];
            }
        }
        if (!$articles) {
            throw new \InvalidArgumentException('No eligible article candidates.');
        }
        return $articles;
    }
}
