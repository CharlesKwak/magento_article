<?php
declare(strict_types=1);

// Loaded in isolated PHPUnit workers. No Magento installation or database is required.
namespace Magento\Framework {
    class DataObject extends Model\AbstractModel {}
}
namespace Magento\Framework\Exception {
    if (!class_exists(LocalizedException::class, false)) {
        class LocalizedException extends \Exception
        {
            public function __construct($phrase, ?\Exception $cause = null) { parent::__construct((string) $phrase, 0, $cause); }
        }
    }
    if (!class_exists(NoSuchEntityException::class, false)) {
        class NoSuchEntityException extends LocalizedException {}
    }
}
namespace Magento\Framework\App {
    class ResourceConnection
    {
        public array $ids = [7];
        public array $snapshots = [];
        public bool $fail = false;
        public function getConnection() { return $this; }
        public function getTableName($name) { return $name; }
        public function isTableExists($table) { return true; }
        public function select() { return $this; }
        public function from(...$args) { return $this; }
        public function where(...$args) { return $this; }
        public function fetchCol($select) { return $this->ids; }
        public function beginTransaction() { $this->snapshots[] = $this->ids; }
        public function commit() { array_pop($this->snapshots); }
        public function rollBack() { $this->ids = array_pop($this->snapshots); }
        public function delete(...$args) { $this->ids = []; }
        public function insertMultiple($table, $rows)
        {
            if ($this->fail) {
                throw new \RuntimeException('Failed to insert');
            }
            $this->ids = array_column($rows, 'product_id');
        }
    }
}
namespace Magento\Catalog\Api {
    interface ProductRepositoryInterface {}
}
namespace Magento\Catalog\Model {
    class Config
    {
        public function getProductAttributes() { return ['name']; }
    }
    class Product extends \Magento\Framework\Model\AbstractModel
    {
        public const CACHE_TAG = 'cat_p';
        public function isSaleable() { return (bool) $this->getSaleable(); }
        public function getTypeInstance() { return $this; }
        public function isPossibleBuyFromList($product) { return true; }
    }
}
namespace Magento\Catalog\Model\Product {
    class Type { public const TYPE_SIMPLE = 'simple'; }
    class Visibility
    {
        public function getVisibleInCatalogIds() { return [2, 4]; }
    }
}
namespace Magento\Catalog\Model\Product\Attribute\Source {
    class Status { public const STATUS_ENABLED = 1; }
}
namespace Magento\Catalog\Model\ResourceModel\Product {
    class CollectionFactory
    {
        public function __construct(private $products) {}
        public function create() { return $this->products; }
    }
}
namespace Magento\Catalog\Block\Product {
    class AbstractProduct extends \Magento\Framework\View\Element\Template {}
}
