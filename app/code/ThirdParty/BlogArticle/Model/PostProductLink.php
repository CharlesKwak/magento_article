<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use ThirdParty\BlogArticle\Model\Catalog\ProductReference;

/**
 * Many-to-many link between blog posts and catalog products (by product ID).
 */
class PostProductLink
{
    private ResourceConnection $resource;
    private ProductRepositoryInterface $productRepository;

    public function __construct(
        ResourceConnection $resource,
        ProductRepositoryInterface $productRepository
    ) {
        $this->resource = $resource;
        $this->productRepository = $productRepository;
    }

    /**
     * @return int[]
     */
    public function getProductIdsForPost(int $postId): array
    {
        if ($postId <= 0 || !$this->tableExists()) {
            return [];
        }
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName('thirdparty_blogarticle_post_product');
        $select = $connection->select()
            ->from($table, ['product_id'])
            ->where('post_id = ?', $postId);
        return array_map('intval', $connection->fetchCol($select));
    }

    /**
     * @return int[]
     */
    public function getPostIdsForProduct(int $productId): array
    {
        if ($productId <= 0 || !$this->tableExists()) {
            return [];
        }
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName('thirdparty_blogarticle_post_product');
        $select = $connection->select()
            ->from($table, ['post_id'])
            ->where('product_id = ?', $productId);
        return array_map('intval', $connection->fetchCol($select));
    }

    /** Encode separator characters so SKUs round-trip through Admin and CSV. */
    public static function skuToken(string $sku): string
    {
        return 'sku:' . rawurlencode($sku);
    }

    /** @return list<int> */
    public function resolveProductIds(string $input): array
    {
        $tokens = preg_split('/[\s,;]+/', trim($input), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (!$tokens && trim($input) !== '') {
            throw new LocalizedException(__('Enter valid product references or leave the field blank.'));
        }
        $ids = [];
        foreach (array_unique($tokens) as $token) {
            try {
                if (str_starts_with($token, 'id:')) {
                    $id = $this->requireProductId(substr($token, 3));
                } elseif (str_starts_with($token, 'sku:')) {
                    $sku = rawurldecode(substr($token, 4));
                    if ($sku === '' || preg_match('/[\x00-\x1f\x7f]/', $sku)) {
                        throw new LocalizedException(__('Enter a valid SKU after sku:'));
                    }
                    $id = (int) $this->productRepository->get($sku)->getId();
                } else {
                    // A literal SKU wins. Only fall back to legacy numeric IDs on an actual miss.
                    try {
                        $id = (int) $this->productRepository->get($token)->getId();
                    } catch (NoSuchEntityException $missing) {
                        if (!ctype_digit($token)) {
                            throw $missing;
                        }
                        $id = $this->requireProductId($token);
                    }
                }
                if ($id <= 0) {
                    throw new LocalizedException(__('Invalid linked product.'));
                }
                $ids[$id] = $id;
            } catch (NoSuchEntityException $missing) {
                throw new LocalizedException(__('No product matches "%1". Check the SKU or ID.', $token));
            } catch (LocalizedException $error) {
                throw $error;
            } catch (\Exception $error) {
                throw new LocalizedException(__('Could not verify product links. Please try again.'), $error);
            }
        }
        return array_values($ids);
    }

    /** API IDs must never pass through the free-text SKU resolver. */
    public function validateProductIds(array $ids): array
    {
        $verified = [];
        foreach ($ids as $value) {
            $id = $this->requireProductId($value);
            $verified[$id] = $id;
        }
        return array_values($verified);
    }

    private function requireProductId(mixed $value): int
    {
        $id = ProductReference::id($value);
        if ((int) $this->productRepository->getById($id)->getId() !== $id) {
            throw new LocalizedException(__('Enter a positive product ID.'));
        }
        return $id;
    }

    public function setProductsFromInput(int $postId, string $input): void
    {
        $this->replaceLinks($postId, $this->resolveProductIds($input));
    }

    /** Replace already resolved IDs atomically, including intentional clears. */
    public function replaceLinks(int $postId, array $productIds): void
    {
        if ($postId <= 0 || !$this->tableExists()) {
            if ($productIds) {
                throw new LocalizedException(__('Product links are unavailable. Check the module installation.'));
            }
            return;
        }
        $rows = [];
        foreach ($productIds as $id) {
            if (!is_int($id) || $id <= 0) {
                throw new LocalizedException(__('Enter a positive product ID.'));
            }
            $rows[$id] = ['post_id' => $postId, 'product_id' => $id];
        }

        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName('thirdparty_blogarticle_post_product');
        $connection->beginTransaction();
        try {
            $connection->delete($table, ['post_id = ?' => $postId]);
            if ($rows) {
                $connection->insertMultiple($table, array_values($rows));
            }
            $connection->commit();
        } catch (\Throwable $error) {
            $connection->rollBack();
            throw $error;
        }
    }

    /** @return list<string> */
    public function getProductSkusForPost(int $postId, bool $strict = false): array
    {
        $skus = [];
        foreach ($this->getProductIdsForPost($postId) as $productId) {
            try {
                $skus[] = (string) $this->productRepository->getById($productId)->getSku();
            } catch (NoSuchEntityException $missing) {
                if ($strict) {
                    throw $missing;
                }
            }
        }
        return $skus;
    }

    private function tableExists(): bool
    {
        $connection = $this->resource->getConnection();
        return $connection->isTableExists(
            $this->resource->getTableName('thirdparty_blogarticle_post_product')
        );
    }
}
