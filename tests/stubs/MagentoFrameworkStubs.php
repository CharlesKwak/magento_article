<?php

/**
 * Minimal Magento Framework stubs for repository smoke tests.
 * Not a substitute for a real Magento install — only enough to autoload
 * registration.php and reflect/mock module classes under PHPUnit.
 */

namespace Magento\Framework\Component {
    if (!class_exists(ComponentRegistrar::class, false)) {
        class ComponentRegistrar
        {
            public const MODULE = 'module';
            public const LIBRARY = 'library';
            public const THEME = 'theme';
            public const LANGUAGE = 'language';

            /** @var array<string, array<string, string>> */
            private static $paths = [];

            public static function register($type, $componentName, $path): void
            {
                self::$paths[$type][$componentName] = $path;
            }

            public static function getPath($type, $componentName): ?string
            {
                return self::$paths[$type][$componentName] ?? null;
            }
        }
    }
}

namespace Magento\Framework\View\Element {
    class Template
    {
        public function __construct($context = null, array $data = []) {}
    }
}

namespace Magento\Framework\View\Element\Template {
    class Context {}
}

namespace Magento\Framework\Data {
    interface OptionSourceInterface
    {
        public function toOptionArray();
    }
}

namespace Magento\Framework\DB\Sql {
    class Expression
    {
        public function __construct(public string $sql)
        {
        }
    }
}

namespace Magento\Framework {
    class Url
    {
        public const REWRITE_REQUEST_PATH_ALIAS = 'rewrite_request_path';
    }

    interface UrlInterface
    {
        public function getUrl($routePath = null, $routeParams = null);
    }

    if (!interface_exists(ObjectManagerInterface::class, false)) {
        interface ObjectManagerInterface
        {
            /**
             * @param string $type
             * @param array $arguments
             * @return mixed
             */
            public function create($type, array $arguments = []);

            /**
             * @param string $type
             * @return mixed
             */
            public function get($type);

            /**
             * @param mixed $object
             * @return void
             */
            public function configure(array $configuration);
        }
    }
}

namespace Magento\Framework\Model {
    if (!class_exists(AbstractModel::class, false)) {
        /**
         * Lightweight stand-in so entity models (Post, Category, …) can be
         * instantiated with plain array data in smoke tests.
         */
        abstract class AbstractModel
        {
            /** @var array<string, mixed> */
            protected $_data = [];

            public function __construct(array $data = [])
            {
                $this->_data = $data;
            }

            public function getId()
            {
                return $this->_data['id'] ?? null;
            }

            public function setId($id)
            {
                $this->_data['id'] = $id;
                return $this;
            }

            public function getData($key = '')
            {
                if ($key === '') {
                    return $this->_data;
                }
                return $this->_data[$key] ?? null;
            }

            public function setData($key, $value = null)
            {
                if (is_array($key)) {
                    $this->_data = $key;
                } else {
                    $this->_data[$key] = $value;
                }
                return $this;
            }

            /**
             * Magic getX()/setX() mapped to snake_case data keys.
             */
            public function __call($method, $args)
            {
                $key = strtolower((string) preg_replace('/(.)([A-Z])/', '$1_$2', substr($method, 3)));
                if (strpos($method, 'get') === 0) {
                    return $this->_data[$key] ?? null;
                }
                if (strpos($method, 'set') === 0) {
                    $this->_data[$key] = $args[0] ?? null;
                    return $this;
                }
                throw new \BadMethodCallException($method);
            }

            /**
             * @param string $resourceModel
             */
            protected function _init($resourceModel): void
            {
            }
        }
    }
}

namespace Magento\Framework\DataObject {
    if (!interface_exists(IdentityInterface::class, false)) {
        interface IdentityInterface
        {
            /**
             * @return string[]
             */
            public function getIdentities();
        }
    }
}

namespace Magento\Store\Model {
    interface ScopeInterface
    {
        public const SCOPE_STORE = 'store';
        public const SCOPE_WEBSITES = 'websites';
        public const SCOPE_WEBSITE = 'website';
    }

    if (!interface_exists(StoreManagerInterface::class, false)) {
        interface StoreManagerInterface
        {
        }
    }
}

namespace Magento\Framework\Model\ResourceModel\Db\Collection {
    if (!class_exists(AbstractCollection::class, false)) {
        /**
         * Lightweight stand-in so Collection classes can be loaded for reflection.
         * Not used for real DB operations in smoke tests.
         */
        abstract class AbstractCollection implements \IteratorAggregate, \Countable
        {
            /** @var array<int, mixed> */
            protected $_items = [];

            protected function _construct()
            {
            }

            /**
             * @param string $model
             * @param string $resourceModel
             */
            protected function _init($model, $resourceModel): void
            {
            }

            public function getIterator(): \Traversable
            {
                return new \ArrayIterator($this->_items);
            }

            public function count(): int
            {
                return count($this->_items);
            }
        }
    }
}

namespace Magento\Framework\App {
    interface RouterInterface
    {
        public function match(RequestInterface $request);
    }

    class ActionFactory
    {
        public function create($actionName) {}
    }

    interface RequestInterface
    {
        public function getParam($key, $defaultValue = null);
    }
}

namespace Magento\Framework\App\Action {
    interface HttpGetActionInterface
    {
        public function execute();
    }

    if (!interface_exists(HttpPostActionInterface::class, false)) {
        interface HttpPostActionInterface
        {
            public function execute();
        }
    }
}

namespace Magento\Framework\App\Request {
    if (!class_exists(InvalidRequestException::class, false)) {
        class InvalidRequestException extends \RuntimeException {}
    }
}

namespace Magento\Framework\App {
    if (!interface_exists(CsrfAwareActionInterface::class, false)) {
        interface CsrfAwareActionInterface
        {
            public function createCsrfValidationException(RequestInterface $request): ?\Magento\Framework\App\Request\InvalidRequestException;
            public function validateForCsrf(RequestInterface $request): ?bool;
        }
    }

    if (!interface_exists(CacheInterface::class, false)) {
        interface CacheInterface
        {
            public function load($identifier);
            public function save($data, $identifier, $tags = [], $lifeTime = null);
        }
    }
}

namespace Magento\Framework\App\Cache {
    if (!interface_exists(TypeListInterface::class, false)) {
        interface TypeListInterface
        {
            public function cleanType($typeCode);
        }
    }
}

namespace Magento\Framework\App\Config {
    interface ScopeConfigInterface
    {
        public const SCOPE_TYPE_DEFAULT = 'default';
        public function getValue($path, $scopeType = null, $scopeCode = null);
        public function isSetFlag($path, $scopeType = null, $scopeCode = null);
    }
}

namespace Magento\Framework\App\Config\Storage {
    if (!interface_exists(WriterInterface::class, false)) {
        interface WriterInterface
        {
            public function save($path, $value, $scope = 'default', $scopeId = 0);
            public function delete($path, $scope = 'default', $scopeId = 0);
        }
    }
}

namespace Magento\Framework\Encryption {
    interface EncryptorInterface
    {
        public function encrypt($data);
        public function decrypt($data);
    }
}

namespace Magento\Framework\HTTP\Client {
    if (!class_exists(Curl::class, false)) {
        class Curl
        {
            public function setTimeout($value): void {}
            public function setOption($name, $value): void {}
            public function addHeader($name, $value): void {}
            public function post($uri, $params): void {}
            public function get($uri): void {}
            public function getStatus(): int { return 200; }
            public function getBody(): string { return ''; }
            public function getHeaders(): array { return []; }
        }
    }

    if (!class_exists(CurlFactory::class, false)) {
        class CurlFactory
        {
            public function create(array $data = []): Curl { return new Curl(); }
        }
    }
}

namespace Magento\Framework\Exception {
    if (!class_exists(LocalizedException::class, false)) {
        class LocalizedException extends \Exception
        {
            public function __construct($phrase = '', ?\Throwable $cause = null)
            {
                parent::__construct((string) $phrase, 0, $cause);
            }
        }
    }
    if (!class_exists(NoSuchEntityException::class, false)) {
        class NoSuchEntityException extends LocalizedException {}
    }
}

namespace Magento\Framework\Controller\Result {
    if (!class_exists(Json::class, false)) {
        class Json
        {
            public array $headers = [];
            public int $status = 200;
            public mixed $data = null;

            public function setHeader($key, $value, $replace = false): self
            {
                $this->headers[$key] = $value;
                return $this;
            }

            public function setHttpResponseCode($status): self
            {
                $this->status = (int) $status;
                return $this;
            }

            public function setData($data, $cycleCheck = false, $options = []): self
            {
                $this->data = $data;
                return $this;
            }
        }
    }

    if (!class_exists(JsonFactory::class, false)) {
        class JsonFactory
        {
            public function create(): Json { return new Json(); }
        }
    }

    class RawFactory
    {
        public function create(): Raw
        {
            return new Raw();
        }
    }

    class Raw
    {
        public array $headers = [];
        public int $status = 200;
        public string $body;

        public function setHeader($key, $value, $replace = false): self
        {
            $this->headers[$key] = $value;
            return $this;
        }

        public function setHttpResponseCode($status): self
        {
            $this->status = $status;
            return $this;
        }

        public function setContents($body): self
        {
            $this->body = $body;
            return $this;
        }
    }
}

namespace {
    if (!function_exists('__')) {
        function __(string $phrase, ...$args): string
        {
            return preg_replace_callback('/%(\d+)/', static fn ($m) => $args[$m[1] - 1], $phrase);
        }
    }
}
