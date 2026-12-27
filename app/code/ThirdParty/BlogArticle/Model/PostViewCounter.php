<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model;

use Magento\Framework\App\ResourceConnection;

/**
 * Increments storefront view counters without loading the full post model.
 */
class PostViewCounter
{
    private ResourceConnection $resource;

    public function __construct(ResourceConnection $resource)
    {
        $this->resource = $resource;
    }

    public function increment(int $postId): void
    {
        if ($postId <= 0) {
            return;
        }
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName('thirdparty_blogarticle_post');
        if (!$connection->isTableExists($table)
            || !$connection->tableColumnExists($table, 'view_count')
        ) {
            return;
        }
        // Keep MySQL's ON UPDATE timestamp unchanged for views that do not edit the post.
        $connection->query(
            sprintf(
                'UPDATE %s SET `view_count` = `view_count` + 1, `update_time` = `update_time` WHERE `post_id` = ?',
                $table
            ),
            [$postId]
        );
    }
}
