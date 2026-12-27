<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Discovery;

use Magento\Framework\UrlInterface;

/** Store-aware URLs shared by the HTML head, feeds and browser tools. */
class Links
{
    public function __construct(private UrlInterface $url)
    {
    }

    public function home(): string
    {
        return $this->url->getUrl('', ['_direct' => 'blog/', '_nosid' => true]);
    }

    public function index(): string
    {
        return $this->url->getUrl('', ['_direct' => 'blog/llms.txt', '_nosid' => true]);
    }

    public function feed(): string
    {
        return $this->url->getUrl('blog/discovery/feed', ['_nosid' => true]);
    }

    public function search(): string
    {
        return $this->url->getUrl('blog/discovery/search', ['_nosid' => true]);
    }

    public function article(int $id): string
    {
        return $this->url->getUrl('blog/discovery/article', ['_query' => ['id' => $id], '_nosid' => true]);
    }

    public function markdown(int $id): string
    {
        return $this->url->getUrl('blog/discovery/markdown', ['_query' => ['id' => $id], '_nosid' => true]);
    }
}
