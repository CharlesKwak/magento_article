<?php
declare(strict_types=1);

namespace Magento\Framework\App\Config\Storage {
    if (!interface_exists(WriterInterface::class, false)) {
        interface WriterInterface
        {
            public function save($path, $value, $scope = 'default', $scopeId = 0);
            public function delete($path, $scope = 'default', $scopeId = 0);
        }
    }
}

namespace Magento\Framework\App\Cache {
    if (!interface_exists(TypeListInterface::class, false)) {
        interface TypeListInterface
        {
            public function cleanType($typeCode);
            public function invalidate($types);
        }
    }
}

namespace Magento\Framework\App\Config {
    if (!interface_exists(ReinitableConfigInterface::class, false)) {
        interface ReinitableConfigInterface extends ScopeConfigInterface
        {
            public function reinit();
        }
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
            public function create(array $data = []): Curl
            {
                return new Curl();
            }
        }
    }
}

namespace Magento\Framework\App\Action {
    if (!interface_exists(HttpPostActionInterface::class, false)) {
        interface HttpPostActionInterface
        {
            public function execute();
        }
    }
}

namespace Magento\Framework\App\Request {
    if (!class_exists(InvalidRequestException::class, false)) {
        class InvalidRequestException extends \RuntimeException
        {
        }
    }
}

namespace Magento\Framework\App {
    if (!interface_exists(CsrfAwareActionInterface::class, false)) {
        interface CsrfAwareActionInterface
        {
            public function createCsrfValidationException(RequestInterface $request): ?Request\InvalidRequestException;
            public function validateForCsrf(RequestInterface $request): ?bool;
        }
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

            public function setData($data): self
            {
                $this->data = $data;
                return $this;
            }
        }
    }

    if (!class_exists(JsonFactory::class, false)) {
        class JsonFactory
        {
            public function create(): Json
            {
                return new Json();
            }
        }
    }
}

namespace Magento\Backend\App\Action {
    if (!class_exists(Context::class, false)) {
        class Context
        {
            public function __construct(
                public object $request,
                public ?object $authorization = null
            ) {
            }

            public function getRequest(): object
            {
                return $this->request;
            }

            public function getAuthorization(): ?object
            {
                return $this->authorization;
            }
        }
    }
}

namespace Magento\Backend\App {
    if (!class_exists(Action::class, false)) {
        abstract class Action
        {
            public const ADMIN_RESOURCE = 'Magento_Backend::admin';

            protected object $_request;
            protected ?object $_authorization;

            public function __construct(Action\Context $context)
            {
                $this->_request = $context->getRequest();
                $this->_authorization = $context->getAuthorization();
            }

            public function getRequest(): object
            {
                return $this->_request;
            }

            protected function _isAllowed(): bool
            {
                return $this->_authorization === null
                    || $this->_authorization->isAllowed(static::ADMIN_RESOURCE);
            }
        }
    }
}

namespace Symfony\Component\Console\Command {
    if (!class_exists(Command::class, false)) {
        class Command
        {
            public const SUCCESS = 0;
            public const FAILURE = 1;

            private ?string $name;
            private string $description = '';
            /** @var array<string, array<string, mixed>> */
            private array $options = [];

            public function __construct(?string $name = null)
            {
                $this->name = $name;
                $this->configure();
            }

            protected function configure()
            {
            }

            public function setName(string $name): self
            {
                $this->name = $name;
                return $this;
            }

            public function getName(): ?string
            {
                return $this->name;
            }

            public function setDescription(string $description): self
            {
                $this->description = $description;
                return $this;
            }

            public function addOption(string $name, $shortcut = null, $mode = null, string $description = '', $default = null): self
            {
                $this->options[$name] = ['shortcut' => $shortcut, 'mode' => $mode, 'description' => $description, 'default' => $default];
                return $this;
            }

            public function getOptions(): array
            {
                return $this->options;
            }
        }
    }
}

namespace Symfony\Component\Console\Input {
    if (!interface_exists(InputInterface::class, false)) {
        interface InputInterface
        {
            public function getOption(string $name);
        }
    }

    if (!class_exists(InputOption::class, false)) {
        class InputOption
        {
            public const VALUE_NONE = 1;
            public const VALUE_REQUIRED = 2;
            public const VALUE_OPTIONAL = 4;
        }
    }
}

namespace Symfony\Component\Console\Output {
    if (!interface_exists(OutputInterface::class, false)) {
        interface OutputInterface
        {
            public function writeln($messages, int $options = 0);
        }
    }
}

namespace {
    use Magento\Backend\App\Action\Context as BackendActionContext;
    use Magento\Framework\App\Action\HttpPostActionInterface;
    use Magento\Framework\App\Cache\TypeListInterface;
    use Magento\Framework\App\Config\ReinitableConfigInterface;
    use Magento\Framework\App\Config\ScopeConfigInterface;
    use Magento\Framework\App\Config\Storage\WriterInterface;
    use Magento\Framework\App\CsrfAwareActionInterface;
    use Magento\Framework\App\RequestInterface;
    use Magento\Framework\Controller\Result\JsonFactory;
    use Magento\Framework\Controller\Result\RawFactory;
    use Magento\Framework\Encryption\EncryptorInterface;
    use Magento\Framework\HTTP\Client\CurlFactory;
    use Magento\Store\Model\StoreManagerInterface;
    use PHPUnit\Framework\TestCase;
    use ThirdParty\BlogArticle\Api\Data\PostInterface;
    use ThirdParty\BlogArticle\Api\PostRepositoryInterface;
    use ThirdParty\BlogArticle\Console\Command\McpServeCommand;
    use ThirdParty\BlogArticle\Controller\Adminhtml\Studio\Mcp as AdminMcpController;
    use ThirdParty\BlogArticle\Controller\Mcp\Endpoint as HttpMcpEndpoint;
    use ThirdParty\BlogArticle\Model\Analytics\Counters as AnalyticsCounters;
    use ThirdParty\BlogArticle\Model\Editorial\Settings as EditorialSettings;
    use ThirdParty\BlogArticle\Model\Editorial\Studio\DesignPresets;
    use ThirdParty\BlogArticle\Model\Editorial\Studio\StateRepository;
    use ThirdParty\BlogArticle\Model\Editorial\Studio\StudioOrchestrator;
    use ThirdParty\BlogArticle\Model\Health\CatalogSnapshot;
    use ThirdParty\BlogArticle\Model\Health\Report as HealthReport;
    use ThirdParty\BlogArticle\Model\Mcp\Client;
    use ThirdParty\BlogArticle\Model\Mcp\ExternalServerRegistry;
    use ThirdParty\BlogArticle\Model\Mcp\Protocol;
    use ThirdParty\BlogArticle\Model\Mcp\Server;
    use ThirdParty\BlogArticle\Model\Mcp\Settings;
    use ThirdParty\BlogArticle\Model\Post;
    use ThirdParty\BlogArticle\Model\PostFactory;
    use ThirdParty\BlogArticle\Model\PostProductLink;
    use ThirdParty\BlogArticle\Model\PostWriter;
    use ThirdParty\BlogArticle\Model\UrlKeyGenerator;

    final class McpProtocolServerClientTest extends TestCase
    {
        private function makeInMemoryConfig(array $initial = []): array
        {
            $store = $initial;
            $cleaned = [];
            $reinits = 0;

            $encryptor = new class implements EncryptorInterface {
                public function encrypt($data)
                {
                    return 'ENC:' . base64_encode((string) $data);
                }

                public function decrypt($data)
                {
                    $raw = (string) $data;
                    if (str_starts_with($raw, 'ENC:')) {
                        $decoded = base64_decode(substr($raw, 4), true);
                        return is_string($decoded) ? $decoded : '';
                    }
                    return $raw;
                }
            };

            $scopeConfig = new class($store, $reinits) implements ReinitableConfigInterface {
                public function __construct(private array &$store, private int &$reinits)
                {
                }

                public function getValue($path, $scopeType = null, $scopeCode = null)
                {
                    $scope = $scopeType ?: 'default';
                    $code = $scope === 'websites' ? (int) $scopeCode : 0;
                    $key = $scope . ':' . $code . ':' . $path;
                    if (array_key_exists($key, $this->store)) {
                        return $this->store[$key];
                    }
                    return $this->store['default:0:' . $path] ?? null;
                }

                public function isSetFlag($path, $scopeType = null, $scopeCode = null)
                {
                    $val = $this->getValue($path, $scopeType, $scopeCode);
                    if ($val === null) {
                        return false;
                    }
                    return !in_array(strtolower(trim((string) $val)), ['', '0', 'false', 'no', 'off'], true);
                }

                public function reinit()
                {
                    $this->reinits++;
                }
            };

            $writer = new class($store) implements WriterInterface {
                public function __construct(private array &$store)
                {
                }

                public function save($path, $value, $scope = 'default', $scopeId = 0)
                {
                    $this->store[$scope . ':' . (int) $scopeId . ':' . $path] = $value;
                }

                public function delete($path, $scope = 'default', $scopeId = 0)
                {
                    unset($this->store[$scope . ':' . (int) $scopeId . ':' . $path]);
                }
            };

            $cache = new class($cleaned) implements TypeListInterface {
                public function __construct(private array &$cleaned)
                {
                }

                public function cleanType($typeCode)
                {
                    $this->cleaned[] = (string) $typeCode;
                }

                public function invalidate($types)
                {
                }
            };

            return [
                'scope' => $scopeConfig,
                'writer' => $writer,
                'encryptor' => $encryptor,
                'cache' => $cache,
                'store' => &$store,
                'cleaned' => &$cleaned,
                'reinits' => &$reinits,
            ];
        }

        private function publicDns(): callable
        {
            return static fn (string $host): array => ['93.184.216.34'];
        }

        public function testProtocolFramingDecodeEncodeAndToolResult(): void
        {
            $decoded = Protocol::decodeRequest('{"jsonrpc":"2.0","id":1,"method":"ping"}');
            self::assertSame('ping', $decoded['method']);
            self::assertFalse(Protocol::isNotification($decoded));

            $notif = Protocol::decodeRequest('{"jsonrpc":"2.0","method":"notifications/initialized"}');
            self::assertTrue(Protocol::isNotification($notif));

            $encodedPing = Protocol::encode(Protocol::success(1, []));
            self::assertSame('{"jsonrpc":"2.0","id":1,"result":{}}', $encodedPing);

            $err = Protocol::error('req-9', Protocol::INVALID_PARAMS, 'Bad param', ['field' => 'skus']);
            self::assertSame(-32602, $err['error']['code']);
            self::assertSame(['field' => 'skus'], $err['error']['data']);

            $toolRes = Protocol::toolResult(['ok' => true], false);
            self::assertFalse($toolRes['isError']);
            self::assertSame('text', $toolRes['content'][0]['type']);
            self::assertSame('{"ok":true}', $toolRes['content'][0]['text']);

            self::assertSame('2024-11-05', Protocol::negotiateVersion('2024-11-05'));
            self::assertSame(Protocol::PROTOCOL_VERSION, Protocol::negotiateVersion('1999-01-01'));

            foreach ([
                ['', Protocol::PARSE_ERROR],
                ['{broken', Protocol::PARSE_ERROR],
                ['[1,2,3]', Protocol::INVALID_REQUEST],
                ['{"jsonrpc":"1.0","id":1,"method":"ping"}', Protocol::INVALID_REQUEST],
                ['{"jsonrpc":"2.0","id":1,"method":""}', Protocol::INVALID_REQUEST],
                ['{"jsonrpc":"2.0","id":[1],"method":"ping"}', Protocol::INVALID_REQUEST],
                ['{"jsonrpc":"2.0","id":1,"method":"ping","params":"bad"}', Protocol::INVALID_REQUEST],
            ] as [$raw, $expectedCode]) {
                try {
                    Protocol::decodeRequest($raw);
                    self::fail('Expected exception for payload: ' . $raw);
                } catch (\InvalidArgumentException $e) {
                    self::assertSame($expectedCode, $e->getCode());
                }
            }
        }

        public function testSettingsDefaultsWebsiteScopeMaskingAndConstantTimeAuth(): void
        {
            $env = $this->makeInMemoryConfig();
            $settings = new Settings($env['scope'], $env['encryptor']);

            // Safe defaults
            self::assertFalse($settings->isServerEnabled());
            self::assertFalse($settings->allowDraftWrites());
            self::assertTrue($settings->allowAgentTools());
            self::assertFalse($settings->isClientEnabled());
            self::assertSame('', $settings->serverTokenHint());
            self::assertFalse($settings->verifyBearerToken('Bearer anything'));

            // Configure default token (<16 chars must fail verification)
            $env['writer']->save(Settings::PATH_SERVER_TOKEN, $env['encryptor']->encrypt('too-short'), 'default', 0);
            self::assertFalse($settings->verifyBearerToken('Bearer too-short'));
            self::assertFalse($settings->statusSummary()['server_token_configured']);

            // Valid 32-char token at website scope 2
            $secret = 'a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6';
            $env['writer']->save(Settings::PATH_SERVER_ENABLED, '1', 'websites', 2);
            $env['writer']->save(Settings::PATH_ALLOW_DRAFT_WRITES, '1', 'websites', 2);
            $env['writer']->save(Settings::PATH_ALLOW_AGENT_TOOLS, '0', 'websites', 2);
            $env['writer']->save(Settings::PATH_SERVER_TOKEN, $env['encryptor']->encrypt($secret), 'websites', 2);

            self::assertFalse($settings->isServerEnabled());
            self::assertTrue($settings->isServerEnabled(2));
            self::assertTrue($settings->allowDraftWrites(2));
            self::assertFalse($settings->allowAgentTools(2));
            self::assertSame('••••o5p6', $settings->serverTokenHint(2));

            self::assertTrue($settings->verifyBearerToken('Bearer ' . $secret, 2));
            self::assertTrue($settings->verifyBearerToken('bearer ' . $secret, 2));
            self::assertFalse($settings->verifyBearerToken('Basic ' . $secret, 2));
            self::assertFalse($settings->verifyBearerToken('Bearer ' . $secret . 'x', 2));
            self::assertFalse($settings->verifyBearerToken("Bearer {$secret}\r\nX-Injected: 1", 2));

            $summary = $settings->statusSummary(2);
            self::assertSame([
                'server_enabled' => true,
                'server_token_configured' => true,
                'server_token_hint' => '••••o5p6',
                'allow_draft_writes' => true,
                'allow_agent_tools' => false,
                'client_enabled' => false,
            ], $summary);
            self::assertStringNotContainsString($secret, json_encode($summary));
        }

        public function testExternalServerRegistryEncryptionMaskingSsrfAndLimits(): void
        {
            $env = $this->makeInMemoryConfig();
            $settings = new Settings($env['scope'], $env['encryptor']);
            $registry = new ExternalServerRegistry(
                $settings,
                $env['writer'],
                $env['encryptor'],
                $env['cache'],
                $env['scope']
            );

            $saved = $registry->upsert([
                'name' => 'PIM Catalog Server',
                'url' => 'https://mcp.pim.example/v1/mcp',
                'enabled' => true,
                'bearer_token' => 'pim-secret-token-9988',
                'allowed_tools' => ['lookup_spec', 'search_brand_guide'],
                'timeout' => 99,
            ], null, $this->publicDns());

            self::assertSame('pim-catalog-server', $saved['id']);
            self::assertTrue($saved['has_token']);
            self::assertSame('••••9988', $saved['token_hint']);
            self::assertArrayNotHasKey('bearer_token', $saved);
            self::assertSame(ExternalServerRegistry::MAX_TIMEOUT, $saved['timeout']);
            self::assertContains('config', $env['cleaned']);

            // Encrypted at rest in config storage
            $storedRaw = $settings->externalServersEncrypted();
            self::assertStringStartsWith('ENC:', $storedRaw);
            self::assertStringNotContainsString('pim-secret-token-9988', $storedRaw);

            // Update with empty token + keep_token=true preserves secret
            $updated = $registry->upsert([
                'id' => 'pim-catalog-server',
                'name' => 'PIM Catalog v2',
                'url' => 'https://mcp.pim.example/v2/mcp',
                'enabled' => true,
                'bearer_token' => '',
                'keep_token' => true,
                'allowed_tools' => 'lookup_spec, get_care_tips',
                'timeout' => 1,
            ], null, $this->publicDns());
            self::assertSame('••••9988', $updated['token_hint']);
            self::assertSame(ExternalServerRegistry::MIN_TIMEOUT, $updated['timeout']);
            self::assertSame('pim-secret-token-9988', $registry->get('pim-catalog-server')['bearer_token']);

            // Reject SSRF & non-HTTPS URLs
            foreach ([
                'http://mcp.pim.example/mcp',
                'https://localhost/mcp',
                'https://127.0.0.1/mcp',
                'https://169.254.169.254/latest/meta-data',
                'https://user:pass@mcp.pim.example/mcp',
            ] as $badUrl) {
                try {
                    $registry->upsert(['name' => 'Bad', 'url' => $badUrl], null, $this->publicDns());
                    self::fail('SSRF/invalid URL was accepted: ' . $badUrl);
                } catch (\InvalidArgumentException $e) {
                    self::assertNotEmpty($e->getMessage());
                }
            }

            // Reject DNS resolving to private RFC1918 IP
            try {
                $registry->upsert(
                    ['name' => 'Rebind', 'url' => 'https://rebind.example/mcp'],
                    null,
                    static fn (string $host): array => ['10.0.0.8']
                );
                self::fail('Private DNS resolution was accepted.');
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('restricted', strtolower($e->getMessage()));
            }

            // Reject > 32 allowed tools
            $tooManyTools = array_map(static fn (int $i): string => 'tool_' . $i, range(1, 33));
            try {
                $registry->upsert([
                    'name' => 'TooManyTools',
                    'url' => 'https://mcp.pim.example/mcp',
                    'allowed_tools' => $tooManyTools,
                ], null, $this->publicDns());
                self::fail('More than 32 allowed_tools should be rejected.');
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('32', $e->getMessage());
            }

            // Enforce max 10 servers
            for ($i = 2; $i <= ExternalServerRegistry::MAX_SERVERS; $i++) {
                $registry->upsert([
                    'id' => 'srv-' . $i,
                    'name' => 'Server ' . $i,
                    'url' => 'https://mcp' . $i . '.example/mcp',
                ], null, $this->publicDns());
            }
            try {
                $registry->upsert([
                    'id' => 'srv-11',
                    'name' => 'Server 11',
                    'url' => 'https://mcp11.example/mcp',
                ], null, $this->publicDns());
                self::fail('11th server should be rejected.');
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('10', $e->getMessage());
            }

            // Delete
            self::assertTrue($registry->delete('pim-catalog-server'));
            self::assertFalse($registry->delete('pim-catalog-server'));
            self::assertNull($registry->get('pim-catalog-server'));
        }

        public function testClientJsonSseParsingSsrfRejectionSizeCapAndAllowList(): void
        {
            $recordedRequests = [];
            $responses = [];

            $curlFactory = new class($recordedRequests, $responses) extends CurlFactory {
                public function __construct(private array &$recorded, private array &$responses)
                {
                }

                public function create(array $data = []): \Magento\Framework\HTTP\Client\Curl
                {
                    return new class($this->recorded, $this->responses) extends \Magento\Framework\HTTP\Client\Curl {
                        private array $headers = [];
                        private array $options = [];
                        private int $timeout = 0;
                        private array $resp = ['status' => 200, 'body' => '', 'headers' => []];

                        public function __construct(private array &$recorded, private array &$responses)
                        {
                        }

                        public function setTimeout($value): void
                        {
                            $this->timeout = (int) $value;
                        }

                        public function setOption($name, $value): void
                        {
                            $this->options[(int) $name] = $value;
                        }

                        public function addHeader($name, $value): void
                        {
                            $this->headers[(string) $name] = (string) $value;
                        }

                        public function post($uri, $params): void
                        {
                            $this->recorded[] = [
                                'url' => (string) $uri,
                                'body' => (string) $params,
                                'headers' => $this->headers,
                                'options' => $this->options,
                                'timeout' => $this->timeout,
                            ];
                            $this->resp = array_shift($this->responses) ?? ['status' => 500, 'body' => '', 'headers' => []];
                        }

                        public function getStatus(): int
                        {
                            return (int) $this->resp['status'];
                        }

                        public function getBody(): string
                        {
                            return (string) $this->resp['body'];
                        }

                        public function getHeaders(): array
                        {
                            return (array) $this->resp['headers'];
                        }
                    };
                }
            };

            $client = new Client($curlFactory);

            // 1. JSON Streamable HTTP initialize + tools/list with session ID forwarding
            $responses = [
                [
                    'status' => 200,
                    'headers' => ['Content-Type' => 'application/json', 'Mcp-Session-Id' => 'sess-abc-123'],
                    'body' => json_encode([
                        'jsonrpc' => '2.0',
                        'id' => 1,
                        'result' => [
                            'protocolVersion' => '2025-03-26',
                            'serverInfo' => ['name' => 'pim-mcp', 'version' => '1.2.0'],
                        ],
                    ], JSON_THROW_ON_ERROR),
                ],
                [
                    'status' => 200,
                    'headers' => ['Content-Type' => 'text/event-stream; charset=utf-8'],
                    'body' => ": keepalive\n"
                        . "event: message\n"
                        . 'data: {"jsonrpc":"2.0","method":"notifications/progress","params":{"progress":1}}' . "\n\n"
                        . "event: message\n"
                        . 'data: {"jsonrpc":"2.0","id":2,"result":{"tools":[{"name":"lookup_sku","description":"Fetch PIM spec"}]}}' . "\n\n",
                ],
            ];

            $discovery = $client->testAndDiscover([
                'url' => 'https://mcp.example.com/endpoint',
                'bearer_token' => 'secret-client-token',
                'timeout' => 10,
            ], $this->publicDns());

            self::assertTrue($discovery['ok']);
            self::assertSame('pim-mcp', $discovery['server_info']['name']);
            self::assertSame('2025-03-26', $discovery['protocol_version']);
            self::assertCount(1, $discovery['tools']);
            self::assertSame('lookup_sku', $discovery['tools'][0]['name']);

            // Verify security headers & curl options
            self::assertCount(2, $recordedRequests);
            self::assertSame('application/json, text/event-stream', $recordedRequests[0]['headers']['Accept']);
            self::assertSame('2025-03-26', $recordedRequests[0]['headers']['MCP-Protocol-Version']);
            self::assertSame('Bearer secret-client-token', $recordedRequests[0]['headers']['Authorization']);
            self::assertFalse($recordedRequests[0]['options'][CURLOPT_FOLLOWLOCATION]);
            self::assertSame(5, $recordedRequests[0]['options'][CURLOPT_CONNECTTIMEOUT]);
            self::assertSame('sess-abc-123', $recordedRequests[1]['headers']['Mcp-Session-Id']);

            // 2. Allow-list enforcement: fails closed with ZERO outbound HTTP requests
            $beforeCount = count($recordedRequests);
            $blockedNotListed = $client->callTool([
                'url' => 'https://mcp.example.com/endpoint',
                'allowed_tools' => ['lookup_sku'],
            ], 'drop_database', [], $this->publicDns());
            self::assertFalse($blockedNotListed['ok']);
            self::assertTrue($blockedNotListed['is_error']);
            self::assertCount($beforeCount, $recordedRequests);

            $blockedEmptyList = $client->callTool([
                'url' => 'https://mcp.example.com/endpoint',
                'allowed_tools' => [],
            ], 'lookup_sku', [], $this->publicDns());
            self::assertFalse($blockedEmptyList['ok']);
            self::assertCount($beforeCount, $recordedRequests);

            // 3. Allowed SSE tool call succeeds
            $responses = [[
                'status' => 200,
                'headers' => ['Content-Type' => 'text/event-stream'],
                'body' => "data: {\"jsonrpc\":\"2.0\",\"id\":1,\"result\":{\"content\":[{\"type\":\"text\",\"text\":\"Ceramic mug 350ml\"}],\"isError\":false}}\n\n",
            ]];
            $okCall = $client->callTool([
                'url' => 'https://mcp.example.com/endpoint',
                'allowed_tools' => ['lookup_sku'],
            ], 'lookup_sku', ['sku' => 'MUG-01'], $this->publicDns());
            self::assertTrue($okCall['ok']);
            self::assertFalse($okCall['is_error']);
            self::assertSame('Ceramic mug 350ml', $okCall['content']);

            // 4. SSRF & header injection fail closed with ZERO outbound HTTP requests
            $beforeSsrf = count($recordedRequests);
            $ssrfRes = $client->testAndDiscover(['url' => 'https://169.254.169.254/latest/meta-data'], $this->publicDns());
            self::assertFalse($ssrfRes['ok']);
            $crlfRes = $client->testAndDiscover([
                'url' => 'https://mcp.example.com/endpoint',
                'bearer_token' => "bad\r\nX-Evil: 1",
            ], $this->publicDns());
            self::assertFalse($crlfRes['ok']);
            self::assertCount($beforeSsrf, $recordedRequests);

            // 5. Response body > 64KB rejected
            $responses = [[
                'status' => 200,
                'headers' => ['Content-Type' => 'application/json'],
                'body' => str_repeat('a', Client::MAX_RESPONSE_BYTES + 1),
            ]];
            $oversized = $client->callTool([
                'url' => 'https://mcp.example.com/endpoint',
                'allowed_tools' => ['lookup_sku'],
            ], 'lookup_sku', [], $this->publicDns());
            self::assertFalse($oversized['ok']);
            self::assertStringContainsString('64KB', $oversized['content']);
        }

        public function testInboundServerToolsResourcesPromptsAndDraftOnlySafety(): void
        {
            $env = $this->makeInMemoryConfig();
            $settings = new Settings($env['scope'], $env['encryptor']);

            $editorialSettings = $this->createMock(EditorialSettings::class);
            $editorialConfigured = false;
            $editorialSettings->method('enabled')->willReturnCallback(static function () use (&$editorialConfigured) {
                return $editorialConfigured;
            });

            $savedPosts = [];
            $savedStates = [];

            $postRepo = $this->createMock(PostRepositoryInterface::class);
            $samplePost = $this->createMock(PostInterface::class);
            $samplePost->method('getPostId')->willReturn(42);
            $samplePost->method('getTitle')->willReturn('Matcha Whisk Guide');
            $samplePost->method('getUrlKey')->willReturn('matcha-whisk-guide');
            $samplePost->method('getAuthor')->willReturn('Editorial Desk');
            $samplePost->method('getContent')->willReturn('<h2>Choosing Bamboo</h2><p>Pick 80 prongs.</p><p>[blog-products]</p>');
            $samplePost->method('getIsActive')->willReturn(1);
            $samplePost->method('getStoreId')->willReturn(1);
            $samplePost->method('getTagIds')->willReturn([3]);
            $samplePost->method('getProductIds')->willReturn([101]);
            $postRepo->method('getList')->willReturn([$samplePost]);
            $postRepo->method('getListTotalCount')->willReturn(1);
            $postRepo->method('getById')->willReturn($samplePost);
            $postRepo->method('getByUrlKey')->willReturn($samplePost);

            $postFactory = $this->createMock(PostFactory::class);
            $existingActiveId = 42;
            $existingDraftId = 55;
            $postFactory->method('create')->willReturnCallback(static function () use ($existingActiveId, $existingDraftId) {
                return new class($existingActiveId, $existingDraftId) extends Post {
                    public function __construct(private int $activeId, private int $draftId)
                    {
                        parent::__construct();
                    }

                    public function load($id, $field = null)
                    {
                        if ((int) $id === $this->activeId) {
                            $this->setData(['id' => $this->activeId, 'title' => 'Live Post', 'is_active' => 1]);
                        } elseif ((int) $id === $this->draftId) {
                            $this->setData(['id' => $this->draftId, 'title' => 'Old Draft', 'is_active' => 0]);
                        }
                        return $this;
                    }
                };
            });

            $postWriter = $this->createMock(PostWriter::class);
            $postWriter->method('save')->willReturnCallback(static function (Post $post, array $tags, ?array $products) use (&$savedPosts) {
                if (!$post->getId()) {
                    $post->setId(99);
                }
                $savedPosts[] = ['post' => $post->getData(), 'tags' => $tags, 'products' => $products];
            });

            $urlGen = $this->createMock(UrlKeyGenerator::class);
            $urlGen->method('generate')->willReturnCallback(static fn (string $src): string => strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $src), '-')));

            $links = $this->createMock(PostProductLink::class);
            $links->method('resolveProductIds')->willReturn([101, 102]);

            $catalog = $this->createMock(CatalogSnapshot::class);
            $catalog->method('load')->willReturn([
                101 => ['id' => 101, 'sku' => 'SKU-1', 'name' => 'Whisk', 'price' => 24.0, 'currency' => 'USD', 'problem' => null],
            ]);

            $health = $this->createMock(HealthReport::class);
            $health->method('page')->willReturn(['total' => 1, 'page' => 1, 'pages' => 1, 'flagged' => 0, 'rows' => []]);

            $analytics = $this->createMock(AnalyticsCounters::class);
            $analytics->method('report')->willReturn([['post_id' => 42, 'product_id' => 101, 'sku' => 'SKU-1', 'impressions' => 50, 'clicks' => 12, 'carts' => 3, 'orders' => 1]]);

            $stateRepo = $this->createMock(StateRepository::class);
            $stateRepo->method('load')->willReturnCallback(static function (int $postId): ?array {
                return $postId === 77 ? ['post_id' => 77, 'design_preset' => 'warm-linen', 'wireframe' => ['blocks' => []]] : null;
            });
            $stateRepo->method('save')->willReturnCallback(static function (int $postId, array $state) use (&$savedStates): void {
                $savedStates[$postId] = $state;
            });

            $orchestrator = $this->createMock(StudioOrchestrator::class);
            $orchestrator->method('run')->willReturn([
                'agent' => 'strategist',
                'stage' => 'brief',
                'action' => 'generate_brief',
                'summary' => 'Drafted buying guide brief.',
                'patch' => ['brief' => ['overview' => 'Matcha guide']],
                'warnings' => [],
                'usage' => ['total_tokens' => 420],
                'mcp_used' => [],
            ]);

            $server = new Server(
                $settings,
                $editorialSettings,
                $postRepo,
                null,
                null,
                $postFactory,
                $postWriter,
                $urlGen,
                $links,
                $catalog,
                $health,
                $analytics,
                $stateRepo,
                null,
                null,
                $orchestrator
            );

            // Initialize & notification
            $init = $server->handlePayload(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-03-26']]);
            self::assertSame(Server::SERVER_NAME, $init['result']['serverInfo']['name']);
            self::assertSame(Server::SERVER_VERSION, $init['result']['serverInfo']['version']);
            self::assertNull($server->handlePayload(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']));
            self::assertSame('{"jsonrpc":"2.0","id":2,"result":{}}', $server->handleJson('{"jsonrpc":"2.0","id":2,"method":"ping"}'));

            // Default tools/list exposes ONLY the 7 read-only tools (no save_draft, no run_agent)
            $listDefault = $server->handlePayload(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list']);
            $toolNamesDefault = array_column($listDefault['result']['tools'], 'name');
            self::assertCount(7, $toolNamesDefault);
            self::assertNotContains('blog_save_draft', $toolNamesDefault);
            self::assertNotContains('blog_studio_run_agent', $toolNamesDefault);

            // Calling disabled blog_save_draft fails closed & never writes
            $deniedDraft = $server->handlePayload([
                'jsonrpc' => '2.0',
                'id' => 4,
                'method' => 'tools/call',
                'params' => ['name' => 'blog_save_draft', 'arguments' => ['title' => 'Nope', 'content' => '<p>x</p>']],
            ]);
            self::assertSame(Protocol::INVALID_PARAMS, $deniedDraft['error']['code']);
            self::assertCount(0, $savedPosts);

            // Read-only tools: list posts, get post, health, analytics, catalog snapshot
            $listPostsRes = $server->handlePayload([
                'jsonrpc' => '2.0',
                'id' => 41,
                'method' => 'tools/call',
                'params' => ['name' => 'blog_list_posts', 'arguments' => ['page' => 1, 'page_size' => 10]],
            ]);
            self::assertFalse($listPostsRes['result']['isError']);
            $listPostsData = json_decode($listPostsRes['result']['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
            self::assertSame(1, $listPostsData['total']);
            self::assertSame(42, $listPostsData['items'][0]['post_id']);

            $getPostRes = $server->handlePayload([
                'jsonrpc' => '2.0',
                'id' => 42,
                'method' => 'tools/call',
                'params' => ['name' => 'blog_get_post', 'arguments' => ['url_key' => 'matcha-whisk-guide']],
            ]);
            self::assertFalse($getPostRes['result']['isError']);
            $getPostData = json_decode($getPostRes['result']['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
            self::assertSame('Matcha Whisk Guide', $getPostData['title']);

            $healthRes = $server->handlePayload([
                'jsonrpc' => '2.0',
                'id' => 43,
                'method' => 'tools/call',
                'params' => ['name' => 'blog_get_content_health', 'arguments' => ['store_id' => 1, 'days' => 90]],
            ]);
            self::assertFalse($healthRes['result']['isError']);
            $healthData = json_decode($healthRes['result']['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
            self::assertSame(1, $healthData['total']);

            $analyticsRes = $server->handlePayload([
                'jsonrpc' => '2.0',
                'id' => 44,
                'method' => 'tools/call',
                'params' => ['name' => 'blog_get_commerce_analytics', 'arguments' => ['store_id' => 1, 'days' => 30]],
            ]);
            self::assertFalse($analyticsRes['result']['isError']);
            $analyticsData = json_decode($analyticsRes['result']['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
            self::assertSame(50, $analyticsData['rows'][0]['impressions']);

            $badAnalytics = $server->handlePayload([
                'jsonrpc' => '2.0',
                'id' => 45,
                'method' => 'tools/call',
                'params' => ['name' => 'blog_get_commerce_analytics', 'arguments' => ['store_id' => 1, 'days' => 15]],
            ]);
            self::assertTrue($badAnalytics['result']['isError']);

            $catalogRes = $server->handlePayload([
                'jsonrpc' => '2.0',
                'id' => 5,
                'method' => 'tools/call',
                'params' => ['name' => 'blog_get_catalog_snapshot', 'arguments' => ['skus' => ['SKU-1'], 'store_id' => 1]],
            ]);
            self::assertFalse($catalogRes['result']['isError']);
            $catalogPayload = json_decode($catalogRes['result']['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
            self::assertSame('SKU-1', $catalogPayload['products'][0]['sku']);

            // >8 SKUs rejected
            $tooManySkus = $server->handlePayload([
                'jsonrpc' => '2.0',
                'id' => 6,
                'method' => 'tools/call',
                'params' => ['name' => 'blog_get_catalog_snapshot', 'arguments' => ['skus' => ['S1', 'S2', 'S3', 'S4', 'S5', 'S6', 'S7', 'S8', 'S9']]],
            ]);
            self::assertTrue($tooManySkus['result']['isError']);

            // Studio state fallback to HTML parser (post 42) vs saved state (post 77)
            $parsedState = $server->handlePayload([
                'jsonrpc' => '2.0',
                'id' => 7,
                'method' => 'tools/call',
                'params' => ['name' => 'blog_studio_get_state', 'arguments' => ['post_id' => 42]],
            ]);
            $parsedData = json_decode($parsedState['result']['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
            self::assertSame('parsed_html', $parsedData['source']);
            self::assertNotEmpty($parsedData['state']['wireframe']['blocks']);

            $storedState = $server->handlePayload([
                'jsonrpc' => '2.0',
                'id' => 8,
                'method' => 'tools/call',
                'params' => ['name' => 'blog_studio_get_state', 'arguments' => ['post_id' => 77]],
            ]);
            $storedData = json_decode($storedState['result']['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
            self::assertSame('studio_state', $storedData['source']);
            self::assertSame('warm-linen', $storedData['state']['design_preset']);

            // Wireframe compiler strips raw HTML and enforces single [blog-products]
            $compiled = $server->handlePayload([
                'jsonrpc' => '2.0',
                'id' => 9,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'blog_studio_compile_wireframe',
                    'arguments' => [
                        'wireframe' => [
                            'blocks' => [
                                ['type' => 'hero_lead', 'heading' => 'Guide <script>alert(1)</script>', 'lead' => 'Direct answer.'],
                                ['type' => 'product_cards_slot'],
                                ['type' => 'product_cards_slot'],
                            ],
                        ],
                    ],
                ],
            ]);
            $compiledData = json_decode($compiled['result']['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
            self::assertStringNotContainsString('<script>', $compiledData['html']);
            self::assertSame(1, substr_count($compiledData['html'], '[blog-products]'));

            // Enable draft writes + AI Studio BYOK
            $env['writer']->save(Settings::PATH_ALLOW_DRAFT_WRITES, '1', 'default', 0);
            $editorialConfigured = true;

            $listAll = $server->handlePayload(['jsonrpc' => '2.0', 'id' => 10, 'method' => 'tools/list']);
            $allNames = array_column($listAll['result']['tools'], 'name');
            self::assertContains('blog_save_draft', $allNames);
            self::assertContains('blog_studio_run_agent', $allNames);

            // blog_save_draft ALWAYS forces is_active = 0 even if caller passes is_active: 1
            $saveDraft = $server->handlePayload([
                'jsonrpc' => '2.0',
                'id' => 11,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'blog_save_draft',
                    'arguments' => [
                        'title' => 'New Buying Draft',
                        'is_active' => 1,
                        'wireframe' => ['blocks' => [['type' => 'hero_lead', 'heading' => 'Intro', 'lead' => 'Lead copy.']]],
                        'studio_state' => ['design_preset' => 'crisp-commerce'],
                    ],
                ],
            ]);
            self::assertFalse($saveDraft['result']['isError']);
            $draftData = json_decode($saveDraft['result']['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
            self::assertSame(0, $draftData['is_active']);
            self::assertSame('draft', $draftData['status']);
            self::assertSame(0, $savedPosts[0]['post']['is_active']);
            self::assertArrayHasKey(99, $savedStates);

            // blog_save_draft REFUSES to overwrite an active/live post (#42)
            $overwriteLive = $server->handlePayload([
                'jsonrpc' => '2.0',
                'id' => 12,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'blog_save_draft',
                    'arguments' => ['post_id' => 42, 'title' => 'Hijack Live', 'content' => '<p>overwrite</p>'],
                ],
            ]);
            self::assertTrue($overwriteLive['result']['isError']);
            self::assertCount(1, $savedPosts);

            // blog_studio_run_agent delegates when enabled
            $agentRes = $server->handlePayload([
                'jsonrpc' => '2.0',
                'id' => 13,
                'method' => 'tools/call',
                'params' => ['name' => 'blog_studio_run_agent', 'arguments' => ['agent' => 'strategist', 'instruction' => 'Plan guide']],
            ]);
            self::assertFalse($agentRes['result']['isError']);
            self::assertStringContainsString('Drafted buying guide brief.', $agentRes['result']['content'][0]['text']);

            // Resources & Prompts
            $resList = $server->handlePayload(['jsonrpc' => '2.0', 'id' => 14, 'method' => 'resources/list']);
            $uris = array_column($resList['result']['resources'], 'uri');
            self::assertSame(['blog://posts', 'blog://health', 'blog://studio/{post_id}', 'blog://presets'], $uris);

            $presetsRead = $server->handlePayload(['jsonrpc' => '2.0', 'id' => 15, 'method' => 'resources/read', 'params' => ['uri' => 'blog://presets']]);
            $presetsJson = json_decode($presetsRead['result']['contents'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
            self::assertSame(array_keys(DesignPresets::all()), array_keys($presetsJson['presets']));

            foreach (['blog://posts', 'blog://health', 'blog://studio/77'] as $uri) {
                $readRes = $server->handlePayload(['jsonrpc' => '2.0', 'id' => 150, 'method' => 'resources/read', 'params' => ['uri' => $uri]]);
                self::assertSame($uri, $readRes['result']['contents'][0]['uri']);
                self::assertSame('application/json', $readRes['result']['contents'][0]['mimeType']);
            }

            $badResource = $server->handlePayload(['jsonrpc' => '2.0', 'id' => 151, 'method' => 'resources/read', 'params' => ['uri' => 'blog://unknown']]);
            self::assertSame(Protocol::INVALID_PARAMS, $badResource['error']['code']);

            $promptsList = $server->handlePayload(['jsonrpc' => '2.0', 'id' => 16, 'method' => 'prompts/list']);
            self::assertSame(
                ['buying-guide-brief', 'md-catalog-audit', 'copywriter-rewrite', 'designer-polish'],
                array_column($promptsList['result']['prompts'], 'name')
            );

            foreach (['buying-guide-brief', 'md-catalog-audit', 'copywriter-rewrite', 'designer-polish'] as $promptName) {
                $promptGet = $server->handlePayload([
                    'jsonrpc' => '2.0',
                    'id' => 17,
                    'method' => 'prompts/get',
                    'params' => ['name' => $promptName, 'arguments' => ['topic' => 'Matcha', 'post_id' => 42, 'skus' => 'SKU-1']],
                ]);
                self::assertNotEmpty($promptGet['result']['messages'][0]['content']['text']);
            }

            $badPrompt = $server->handlePayload([
                'jsonrpc' => '2.0',
                'id' => 18,
                'method' => 'prompts/get',
                'params' => ['name' => 'nonexistent'],
            ]);
            self::assertSame(Protocol::INVALID_PARAMS, $badPrompt['error']['code']);
        }

        public function testHttpEndpointSecurityDisabled404Auth401Limit413Notification202AndOk200(): void
        {
            $env = $this->makeInMemoryConfig();
            $settings = new Settings($env['scope'], $env['encryptor']);
            $server = new Server($settings);

            $request = new class implements RequestInterface {
                public array $headers = [];
                public string $body = '';
                public array $params = [];

                public function getParam($key, $defaultValue = null)
                {
                    return $this->params[$key] ?? $defaultValue;
                }

                public function getHeader(string $name): string|false
                {
                    return $this->headers[$name] ?? false;
                }

                public function getContent(): string
                {
                    return $this->body;
                }
            };

            $endpoint = new HttpMcpEndpoint($request, new RawFactory(), $settings, $server);
            self::assertInstanceOf(HttpPostActionInterface::class, $endpoint);
            self::assertInstanceOf(CsrfAwareActionInterface::class, $endpoint);
            self::assertTrue($endpoint->validateForCsrf($request));
            self::assertNull($endpoint->createCsrfValidationException($request));

            // 1. Disabled by default -> 404
            $res404 = $endpoint->execute();
            self::assertSame(404, $res404->status);
            self::assertSame('no-store', $res404->headers['Cache-Control']);
            self::assertSame('nosniff', $res404->headers['X-Content-Type-Options']);

            // 2. Enable + configure token -> missing/bad token returns 401 + WWW-Authenticate
            $token = '0123456789abcdef0123456789abcdef';
            $env['writer']->save(Settings::PATH_SERVER_ENABLED, '1', 'default', 0);
            $env['writer']->save(Settings::PATH_SERVER_TOKEN, $env['encryptor']->encrypt($token), 'default', 0);

            $res401 = $endpoint->execute();
            self::assertSame(401, $res401->status);
            self::assertSame('Bearer', $res401->headers['WWW-Authenticate']);

            // 3. Valid Bearer token + oversized payload -> 413
            $request->headers['Authorization'] = 'Bearer ' . $token;
            $request->body = str_repeat('x', HttpMcpEndpoint::MAX_BODY_BYTES + 1);
            $res413 = $endpoint->execute();
            self::assertSame(413, $res413->status);

            // 4. Valid notification -> 202 empty body
            $request->body = '{"jsonrpc":"2.0","method":"notifications/initialized"}';
            $res202 = $endpoint->execute();
            self::assertSame(202, $res202->status);
            self::assertSame('', $res202->body);

            // 5. Valid ping -> 200 JSON-RPC response
            $request->body = '{"jsonrpc":"2.0","id":7,"method":"ping"}';
            $res200 = $endpoint->execute();
            self::assertSame(200, $res200->status);
            self::assertSame('2025-03-26', $res200->headers['MCP-Protocol-Version']);
            self::assertSame('{"jsonrpc":"2.0","id":7,"result":{}}', $res200->body);
        }

        public function testStdioCommandFramingAndCleanStdoutSeparation(): void
        {
            $env = $this->makeInMemoryConfig();
            $settings = new Settings($env['scope'], $env['encryptor']);
            $server = new Server($settings);
            $command = new McpServeCommand($server);

            self::assertSame('blogarticle:mcp:serve', $command->getName());

            $in = fopen('php://memory', 'r+b');
            $out = fopen('php://memory', 'r+b');
            $err = fopen('php://memory', 'r+b');

            fwrite($in, '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-03-26"}}' . "\n");
            fwrite($in, '{"jsonrpc":"2.0","method":"notifications/initialized"}' . "\n");
            fwrite($in, "\n");
            fwrite($in, '{"jsonrpc":"2.0","id":2,"method":"ping"}' . "\n");
            fwrite($in, "{invalid-json\n");
            rewind($in);

            $exitCode = $command->serveStreams($in, $out, $err, ['transport' => 'stdio']);
            self::assertSame(0, $exitCode);

            rewind($out);
            $lines = array_values(array_filter(explode("\n", trim((string) stream_get_contents($out)))));
            // Exactly 3 responses (initialize, ping, parse error) — notification produced 0 lines
            self::assertCount(3, $lines);
            $msg1 = json_decode($lines[0], true, 512, JSON_THROW_ON_ERROR);
            $msg2 = json_decode($lines[1], true, 512, JSON_THROW_ON_ERROR);
            $msg3 = json_decode($lines[2], true, 512, JSON_THROW_ON_ERROR);
            self::assertSame(1, $msg1['id']);
            self::assertSame(Server::SERVER_NAME, $msg1['result']['serverInfo']['name']);
            self::assertSame(2, $msg2['id']);
            self::assertSame(Protocol::PARSE_ERROR, $msg3['error']['code']);

            fclose($in);
            fclose($out);
            fclose($err);
        }

        public function testAdminStudioMcpControllerLifecycle(): void
        {
            $env = $this->makeInMemoryConfig();
            $settings = new Settings($env['scope'], $env['encryptor']);
            $registry = new ExternalServerRegistry($settings, $env['writer'], $env['encryptor'], $env['cache'], $env['scope']);
            $client = $this->createMock(Client::class);
            $client->method('testAndDiscover')->willReturn([
                'ok' => true,
                'server_info' => ['name' => 'demo-mcp', 'version' => '1.0'],
                'protocol_version' => '2025-03-26',
                'tools' => [['name' => 'search_specs', 'description' => 'Search']],
                'error' => null,
                'latency_ms' => 14,
            ]);

            $request = new class {
                public array $post = [];
                public function getPostValue(): array
                {
                    return $this->post;
                }
            };

            $controller = new AdminMcpController(
                new BackendActionContext($request),
                new JsonFactory(),
                $settings,
                $registry,
                $client,
                $env['writer'],
                $env['encryptor'],
                $env['cache'],
                $env['scope']
            );

            self::assertSame('ThirdParty_BlogArticle::config', AdminMcpController::ADMIN_RESOURCE);

            // 1. status
            $request->post = ['action' => 'status'];
            $statusRes = $controller->execute();
            self::assertSame(200, $statusRes->status);
            self::assertSame('no-store', $statusRes->headers['Cache-Control']);
            self::assertTrue($statusRes->data['ok']);
            self::assertSame('/blog/mcp/endpoint', $statusRes->data['endpoint_url']);
            self::assertSame('php bin/magento blogarticle:mcp:serve', $statusRes->data['stdio_command']);

            // 2. generate_token -> returns 48-char hex once & stores encrypted
            $request->post = ['action' => 'generate_token'];
            $genRes = $controller->execute();
            self::assertSame(200, $genRes->status);
            self::assertMatchesRegularExpression('/^[0-9a-f]{48}$/', $genRes->data['generated_token']);
            self::assertTrue($genRes->data['status']['server_token_configured']);
            self::assertSame('••••' . substr($genRes->data['generated_token'], -4), $genRes->data['status']['server_token_hint']);

            // 3. save_inbound rejects short token (<24 chars)
            $request->post = ['action' => 'save_inbound', 'server_enabled' => '1', 'server_token' => 'short-token'];
            $shortRes = $controller->execute();
            self::assertSame(422, $shortRes->status);
            self::assertFalse($shortRes->data['ok']);

            // 4. save_inbound accepts valid settings
            $request->post = [
                'action' => 'save_inbound',
                'server_enabled' => '1',
                'allow_draft_writes' => '1',
                'allow_agent_tools' => '0',
                'client_enabled' => '1',
            ];
            $saveRes = $controller->execute();
            self::assertSame(200, $saveRes->status);
            self::assertTrue($saveRes->data['status']['server_enabled']);
            self::assertTrue($saveRes->data['status']['allow_draft_writes']);
            self::assertFalse($saveRes->data['status']['allow_agent_tools']);
            self::assertTrue($saveRes->data['status']['client_enabled']);

            // 5. test_server with unsaved candidate URL
            $request->post = ['action' => 'test_server', 'url' => 'https://mcp.demo.example/mcp'];
            $testRes = $controller->execute();
            self::assertSame(200, $testRes->status);
            self::assertTrue($testRes->data['ok']);
            self::assertSame('search_specs', $testRes->data['result']['tools'][0]['name']);

            // 6. save_server -> test_server by server_id -> delete_server (200) -> delete_server missing (404)
            $registry->upsert([
                'id' => 'saved-pim',
                'name' => 'Saved PIM',
                'url' => 'https://mcp.demo.example/mcp',
                'bearer_token' => 'saved-secret-token-7788',
            ], null, $this->publicDns());

            $request->post = ['action' => 'test_server', 'server_id' => 'saved-pim'];
            $testSaved = $controller->execute();
            self::assertSame(200, $testSaved->status);
            self::assertTrue($testSaved->data['ok']);

            $request->post = ['action' => 'delete_server', 'server_id' => 'saved-pim'];
            $delOk = $controller->execute();
            self::assertSame(200, $delOk->status);
            self::assertTrue($delOk->data['deleted']);

            $request->post = ['action' => 'delete_server', 'server_id' => 'nonexistent'];
            $delMissing = $controller->execute();
            self::assertSame(404, $delMissing->status);
        }
    }
}
