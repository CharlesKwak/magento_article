<?php
declare(strict_types=1);

// Test-only adapters for Magento classes generated or loaded by a host installation.
namespace Magento\Framework\File {
    if (!class_exists(Csv::class)) {
        class Csv
        {
            public function setDelimiter($delimiter) {}
            public function setEnclosure($enclosure) {}
            public function getData($path): array
            {
                $handle = fopen($path, 'r');
                $rows = [];
                while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                    $rows[] = $row;
                }
                fclose($handle);
                return $rows;
            }
            public function appendData($path, $rows): void
            {
                $handle = fopen($path, 'w');
                foreach ($rows as $row) {
                    fputcsv($handle, $row, ',', '"', '');
                }
                fclose($handle);
            }
        }
    }
}

namespace Magento\Framework\Exception {
    if (!class_exists(LocalizedException::class)) {
        class LocalizedException extends \Exception
        {
            public function __construct($message, ?\Exception $cause = null)
            {
                parent::__construct((string) $message, 0, $cause);
            }
        }
    }
}

namespace Magento\Framework {
    if (!class_exists(DataObject::class)) {
        class DataObject extends Model\AbstractModel {}
    }
    if (!class_exists(Filesystem::class)) {
        class Filesystem {}
    }
}

namespace ThirdParty\BlogArticle\Api\Data {
    if (!class_exists(PostInterfaceFactory::class)) {
        class PostInterfaceFactory
        {
            public function create(): PostInterface
            {
                return new \ThirdParty\BlogArticle\Model\Data\Post();
            }
        }
    }
}

namespace {
    trait MigrationFixtures
    {
        private string $file;

        protected function setUp(): void
        {
            $this->file = tempnam(sys_get_temp_dir(), 'blog-import-');
        }

        protected function tearDown(): void
        {
            unlink($this->file);
        }

        private function stores(): \Magento\Store\Model\StoreManagerInterface
        {
            return new class implements \Magento\Store\Model\StoreManagerInterface {
                public function getStore($id) { return $this; }
                public function getId() { return 3; }
            };
        }

        private function posts(bool $existing): \ThirdParty\BlogArticle\Model\PostFactory
        {
            $posts = $this->createMock(\ThirdParty\BlogArticle\Model\PostFactory::class);
            $posts->method('create')->willReturnCallback(static fn () => new class(
                ['id' => $existing ? 41 : null, 'store_id' => 3, 'is_active' => 1]
            ) extends \ThirdParty\BlogArticle\Model\Post {
                public function load($key, $field)
                {
                    if ($key === 'legacy.html') {
                        $this->setId(null);
                    }
                    return $this->setUrlKey($key);
                }
            });
            return $posts;
        }
    }
}
