<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model;

use Magento\Framework\App\ResourceConnection;

/** Share one commit for the post, tags and product links across Admin and API writes. */
class PostWriter
{
    public function __construct(
        private ResourceConnection $resource,
        private PostTagLink $tags,
        private PostProductLink $products
    ) {
    }

    /** A null product list preserves the existing links. An empty array clears them. */
    public function save(Post $post, array $tagIds, ?array $productIds): void
    {
        $connection = $this->resource->getConnection();
        $connection->beginTransaction();
        try {
            $post->save();
            $id = (int) $post->getId();
            $this->tags->setTagsForPost($id, $tagIds);
            if ($productIds !== null) {
                $this->products->replaceLinks($id, $productIds);
            }
            $connection->commit();
        } catch (\Throwable $error) {
            $connection->rollBack();
            throw $error;
        }
    }
}
