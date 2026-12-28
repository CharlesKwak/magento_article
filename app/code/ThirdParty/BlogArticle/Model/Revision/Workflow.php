<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Revision;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\Editorial\Studio\StateRepository;
use ThirdParty\BlogArticle\Model\Editorial\Studio\WireframeParser;
use ThirdParty\BlogArticle\Model\Health\CatalogSnapshot;
use ThirdParty\BlogArticle\Model\Post;
use ThirdParty\BlogArticle\Model\PostFactory;
use ThirdParty\BlogArticle\Model\PostProductLink;
use ThirdParty\BlogArticle\Model\PostTagLink;
use ThirdParty\BlogArticle\Model\PostVisibility;
use ThirdParty\BlogArticle\Model\PostWriter;

/** Immutable proposals. Both scheduled and interactive publication go through the same locked comparison. */
class Workflow
{
    public const TABLE = 'thirdparty_blogarticle_revision';
    private const POST = 'thirdparty_blogarticle_post';
    private const JSON = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION;

    public function __construct(
        private ResourceConnection $resource,
        private PostFactory $posts,
        private PostVisibility $visibility,
        private PostProductLink $products,
        private PostTagLink $tags,
        private PostWriter $writer,
        private StateRepository $studio,
        private WireframeParser $parser,
        private CatalogSnapshot $catalog,
        private StoreManagerInterface $stores
    ) {
    }

    public function current(int $postId): array
    {
        return $this->capture($this->post($postId));
    }

    public function draft(int $postId, string $baseHash, array $input, int $actorId): int
    {
        return $this->atomic(function () use ($postId, $baseHash, $input, $actorId) {
            $live = $this->capture($this->post($postId, true));
            if ($actorId <= 0 || $live['hash'] !== $baseHash) {
                throw new LocalizedException(__('The live post changed. Reload it and review your changes.'));
            }
            $candidate = $live;
            $source = (int) ($input['source_revision'] ?? 0);
            if ($source > 0) {
                $candidate = $this->revision($postId, $source)['snapshot'];
                if ($candidate['scope']['store_id'] !== $live['scope']['store_id']) {
                    throw new LocalizedException(__('The store scope of this post changed.'));
                }
                $candidate['scope'] = $live['scope'];
            }
            if (isset($input['store_id']) && (int) $input['store_id'] !== $live['scope']['store_id']) {
                throw new LocalizedException(__('Revisions cannot move a post between stores.'));
            }
            $previous = $candidate['fields'];
            $candidate['fields'] = Snapshot::fields($input, $previous);
            if (array_key_exists('product_skus', $input)) {
                if (!is_string($input['product_skus'])) {
                    throw new LocalizedException(__('Invalid product references.'));
                }
                $candidate['product_ids'] = $this->products->resolveProductIds($input['product_skus']);
                sort($candidate['product_ids'], SORT_NUMERIC);
            }
            if (array_key_exists('tag_ids', $input)) {
                $candidate['tag_ids'] = $this->taxonomyIds($input['tag_ids']);
            }
            if (array_key_exists('category_id', $input)) {
                $candidate['category_id'] = $this->taxonomyIds($input['category_id'])[0] ?? null;
            }
            $this->validateReferences($candidate);
            $candidate['catalog'] = $this->catalogFor($candidate);
            $state = $input['studio_state_json'] ?? '';
            if ($state !== '') {
                if (!is_string($state) || strlen($state) > 524288
                    || !is_array($decoded = json_decode($state, true, 64))) {
                    throw new LocalizedException(__('Invalid Studio state.'));
                }
                $candidate['studio'] = array_intersect_key($decoded, array_flip([
                    'brief', 'sitemap', 'wireframe', 'design_preset', 'design_tokens', 'agent_runs'
                ]));
            } elseif ($candidate['studio'] !== null && $previous['content'] !== $candidate['fields']['content']) {
                $candidate['studio'] = $this->parser->parseHtml(
                    $candidate['fields']['content'],
                    $candidate['fields']['title']
                ) + $candidate['studio'];
            }
            return $this->insert($live['hash'], $candidate, $actorId, 'draft');
        });
    }

    public function approve(int $postId, int $revisionId, int $reviewer, string $when = ''): void
    {
        if ($reviewer <= 0) {
            throw new LocalizedException(__('A reviewer is required.'));
        }
        $date = Snapshot::schedule($when, gmdate('Y-m-d H:i:s'));
        $this->apply($postId, $revisionId, $reviewer, $date);
    }

    public function cancel(int $postId, int $revisionId, int $reviewer): void
    {
        $this->atomic(function () use ($postId, $revisionId, $reviewer) {
            $row = $this->revision($postId, $revisionId, true);
            if ($reviewer <= 0 || !in_array($row['status'], ['draft', 'scheduled'], true)) {
                throw new LocalizedException(__('This revision cannot be cancelled.'));
            }
            $this->update($revisionId, ['status' => 'cancelled', 'reviewer_id' => $reviewer]);
        });
    }

    public function publishDue(): int
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $due = $db->fetchPairs($db->select()->from($table, ['revision_id', 'post_id'])
            ->where('status = ?', 'scheduled')->where('publish_at <= ?', gmdate('Y-m-d H:i:s'))
            ->order(['publish_at ASC', 'revision_id ASC'])->limit(50));
        $published = 0;
        foreach ($due as $id => $post) {
            try {
                if ($this->apply((int) $post, (int) $id, null, null)) {
                    $published++;
                }
            } catch (LocalizedException) {
                // A changed or disabled post or invalid catalog must go back to a human reviewer.
                $db->update($table, ['status' => 'conflict'], ['revision_id = ?' => $id, 'status = ?' => 'scheduled']);
            }
        }
        return $published;
    }

    private function apply(int $postId, int $id, ?int $reviewer, ?string $date): bool
    {
        return $this->atomic(function () use ($postId, $id, $reviewer, $date) {
            $row = $this->revision($postId, $id, true);
            $now = gmdate('Y-m-d H:i:s');
            if ($reviewer === null) {
                if ($row['status'] !== 'scheduled' || !$row['reviewer_id'] || !$row['publish_at'] || $row['publish_at'] > $now) {
                    return false;
                }
            } elseif ($row['status'] !== 'draft') {
                throw new LocalizedException(__('Only a draft can be approved.'));
            }
            $post = $this->post($postId, true);
            $live = $this->capture($post);
            $candidate = $row['snapshot'];
            if ($live['hash'] !== $row['base_hash'] || $live['scope'] !== $candidate['scope']) {
                throw new LocalizedException(__('The live post changed. Create a new draft and compare again.'));
            }
            $this->validateReferences($candidate);
            if ($candidate['catalog'] !== $this->catalogFor($candidate)) {
                throw new LocalizedException(__('Catalog data changed. Create a new draft to review it.'));
            }
            $decision = ['reviewer_id' => $reviewer ?? (int) $row['reviewer_id']];
            if ($date !== null) {
                $this->update($id, $decision + ['status' => 'scheduled', 'publish_at' => $date]);
                return false;
            }

            $this->insert($live['hash'], $live, $decision['reviewer_id'], 'archived');
            $post->addData($candidate['fields'] + ['category_id' => $candidate['category_id'], 'update_time' => $now]);
            $this->writer->save($post, $candidate['tag_ids'], $candidate['product_ids']);
            if ($candidate['studio'] === null) {
                $this->studio->delete($postId);
            } else {
                $this->studio->save($postId, $candidate['studio']);
            }
            $this->update($id, $decision + ['status' => 'published', 'published_at' => $now]);
            return true;
        });
    }

    public function revision(int $postId, int $id, bool $lock = false): array
    {
        $db = $this->resource->getConnection();
        $row = $db->fetchRow($db->select()->from($this->resource->getTableName(self::TABLE))
            ->where('post_id = ?', $postId)->where('revision_id = ?', $id)->forUpdate($lock));
        if (!$row) {
            throw new LocalizedException(__('This revision does not exist.'));
        }
        $row['snapshot'] = json_decode($row['snapshot_json'], true, 96, JSON_THROW_ON_ERROR);
        unset($row['snapshot_json']);
        return $row;
    }

    public function history(int $postId, int $page): array
    {
        $db = $this->resource->getConnection();
        $select = $db->select()->from(['r' => $this->resource->getTableName(self::TABLE)], [
            'revision_id', 'post_id', 'store_id', 'status', 'author_id', 'reviewer_id', 'created_at', 'publish_at', 'published_at'
        ])->joinInner(['p' => $this->resource->getTableName(self::POST)], 'p.post_id = r.post_id', ['title']);
        if ($postId > 0) {
            $select->where('r.post_id = ?', $postId);
        }
        return $db->fetchAll($select->order('r.revision_id DESC')->limitPage(max(1, $page), 20));
    }

    private function post(int $id, bool $lock = false): Post
    {
        if ($lock) {
            $db = $this->resource->getConnection();
            $db->fetchOne($db->select()->from($this->resource->getTableName(self::POST), ['post_id'])
                ->where('post_id = ?', $id)->forUpdate(true));
        }
        $post = $this->posts->create()->load($id);
        if (!$post->getId() || !$this->visibility->isActiveAndPublished($post)) {
            throw new LocalizedException(__('Select a published blog post.'));
        }
        return $post;
    }

    private function capture(Post $post): array
    {
        $id = (int) $post->getId();
        $studio = $this->studio->load($id);
        if ($studio !== null) {
            unset($studio['updated_at'], $studio['post_id']);
        }
        $snapshot = [
            'scope' => [
                'post_id' => $id, 'store_id' => (int) $post->getStoreId(), 'url_key' => $post->getUrlKey(),
                'published_at' => $post->getPublishedAt(), 'created_at' => $post->getCreationTime()
            ],
            'fields' => array_intersect_key($post->getData(), Snapshot::FIELDS),
            'category_id' => $post->getCategoryId() ? (int) $post->getCategoryId() : null,
            'tag_ids' => $this->tags->getTagIdsForPost($id),
            'product_ids' => $this->products->getProductIdsForPost($id),
            'studio' => $studio
        ];
        sort($snapshot['tag_ids'], SORT_NUMERIC);
        sort($snapshot['product_ids'], SORT_NUMERIC);
        $snapshot['hash'] = Snapshot::fingerprint($snapshot);
        $snapshot['catalog'] = $this->catalogFor($snapshot);
        return $snapshot;
    }

    private function catalogFor(array $snapshot): array
    {
        $storeId = $snapshot['scope']['store_id'];
        $ids = $storeId ? [$storeId] : array_keys($this->stores->getStores());
        $result = [];
        foreach ($ids as $id) {
            if ($this->stores->getStore($id)->isActive()) {
                $result[$id] = $this->catalog->load($snapshot['product_ids'], (int) $id);
            }
        }
        if (!$result) {
            throw new LocalizedException(__('This post has no active store.'));
        }
        ksort($result, SORT_NUMERIC);
        return $result;
    }

    private function taxonomyIds(mixed $values): array
    {
        if ($values === '' || $values === null || $values === '0') {
            return [];
        }
        $ids = [];
        foreach (is_array($values) ? $values : preg_split('/[\s,]+/', trim((string) $values)) as $value) {
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                throw new LocalizedException(__('Invalid category or tag ID.'));
            }
            $ids[$id] = $id;
        }
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    private function validateReferences(array $candidate): void
    {
        $this->products->validateProductIds($candidate['product_ids']);
        $db = $this->resource->getConnection();
        foreach (['category' => array_filter([$candidate['category_id']]), 'tag' => $candidate['tag_ids']] as $type => $ids) {
            if ($ids) {
                $table = $this->resource->getTableName('thirdparty_blogarticle_' . $type);
                $matching = $db->fetchCol($db->select()->from($table, [$type . '_id'])->where($type . '_id IN (?)', $ids));
                if (count($matching) !== count($ids)) {
                    throw new LocalizedException(__('A referenced category or tag no longer exists.'));
                }
            }
        }
    }

    private function insert(string $hash, array $snapshot, int $editor, string $status): int
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        unset($snapshot['hash']);
        $db->insert($table, [
            'post_id' => $snapshot['scope']['post_id'],
            'store_id' => $snapshot['scope']['store_id'],
            'author_id' => $editor,
            'status' => $status,
            'base_hash' => $hash,
            'snapshot_json' => json_encode($snapshot, self::JSON)
        ]);
        return (int) $db->lastInsertId($table);
    }

    private function update(int $id, array $changes): void
    {
        $this->resource->getConnection()->update($this->resource->getTableName(self::TABLE), $changes, ['revision_id = ?' => $id]);
    }

    private function atomic(callable $action): mixed
    {
        $db = $this->resource->getConnection();
        $db->beginTransaction();
        try {
            $result = $action();
            $db->commit();
            return $result;
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }
}
