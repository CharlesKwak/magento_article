<?php
declare(strict_types=1);

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\HTTP\Client\CurlFactory;
use PHPUnit\Framework\TestCase;
use ThirdParty\BlogArticle\Model\Editorial\Provider\AnthropicProvider;
use ThirdParty\BlogArticle\Model\Editorial\Provider\ConnectionTestResult;
use ThirdParty\BlogArticle\Model\Editorial\Provider\EndpointGuard;
use ThirdParty\BlogArticle\Model\Editorial\Provider\GeminiProvider;
use ThirdParty\BlogArticle\Model\Editorial\Provider\LlmProviderInterface;
use ThirdParty\BlogArticle\Model\Editorial\Provider\LlmRequest;
use ThirdParty\BlogArticle\Model\Editorial\Provider\LlmResponse;
use ThirdParty\BlogArticle\Model\Editorial\Provider\OpenAiCompatibleProvider;
use ThirdParty\BlogArticle\Model\Editorial\Provider\OpenAiProvider;
use ThirdParty\BlogArticle\Model\Editorial\Provider\ProviderCredentials;
use ThirdParty\BlogArticle\Model\Editorial\Provider\ProviderRegistry;
use ThirdParty\BlogArticle\Model\Editorial\Settings;

final class StudioProviderAndByokTest extends TestCase
{
    private function createFakeCurl(): Curl
    {
        return new class extends Curl {
            public int $timeout = 0;
            /** @var array<int|string, mixed> */
            public array $options = [];
            /** @var array<string, string> */
            public array $headers = [];
            public string $lastUri = '';
            public string $lastBody = '';
            public int $status = 200;
            public string $responseBody = '';

            public function setTimeout($value): void
            {
                $this->timeout = (int) $value;
            }

            public function setOption($name, $value): void
            {
                $this->options[$name] = $value;
            }

            public function addHeader($name, $value): void
            {
                $this->headers[(string) $name] = (string) $value;
            }

            public function post($uri, $params): void
            {
                $this->lastUri = (string) $uri;
                $this->lastBody = is_string($params) ? $params : (string) json_encode($params);
            }

            public function getStatus(): int
            {
                return $this->status;
            }

            public function getBody(): string
            {
                return $this->responseBody;
            }
        };
    }

    private function createCurlFactory(Curl $curl): CurlFactory
    {
        return new class ($curl) extends CurlFactory {
            public function __construct(private Curl $curl)
            {
            }

            public function create(array $data = []): Curl
            {
                return $this->curl;
            }
        };
    }

    public function testEndpointGuardBlocksUnsafeSchemesHostsAndIpAddresses(): void
    {
        $publicDns = static fn (string $host): array => ['93.184.216.34'];

        self::assertSame(
            'https://api.example.com/v1',
            EndpointGuard::validateUrl('https://api.example.com/v1', false, $publicDns)
        );
        self::assertSame(
            'https://ipv6.example.com/v1',
            EndpointGuard::validateUrl(
                'https://ipv6.example.com/v1',
                false,
                static fn (): array => ['2606:2800:220:1:248:1893:25c8:1946']
            )
        );
        self::assertSame(
            'https://localhost:8443/v1',
            EndpointGuard::validateUrl('https://localhost:8443/v1', true)
        );

        $unsafeUrls = [
            '',
            'http://api.example.com/v1',
            'file:///etc/passwd',
            'ftp://api.example.com/v1',
            'https://user:pass@api.example.com/v1',
            "https://api.example.com/v1\nX-Injected: 1",
            'https://api.example.com/v1 with space',
            'https://localhost/v1',
            'https://sub.localhost/v1',
            'https://gateway.local/v1',
            'https://llm.internal/v1',
            'https://metadata.google.internal/computeMetadata/v1/',
            'https://127.0.0.1/v1',
            'https://10.0.0.5/v1',
            'https://172.16.10.2/v1',
            'https://192.168.1.50/v1',
            'https://100.64.0.1/v1',
            'https://169.254.169.254/latest/meta-data/',
            'https://[::1]/v1',
            'https://[fe80::1]/v1',
            'https://[fc00::1]/v1',
            'https://[fd12:3456:789a::1]/v1',
            'https://[::ffff:127.0.0.1]/v1',
            'https://[::ffff:8.8.8.8]/v1',
            'https://2130706433/v1',
        ];

        foreach ($unsafeUrls as $url) {
            try {
                EndpointGuard::validateUrl($url, false, $publicDns);
                self::fail('Expected EndpointGuard to reject URL: ' . $url);
            } catch (\InvalidArgumentException $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }

        // DNS rebinding / mixed public+private IP resolution must fail closed.
        try {
            EndpointGuard::validateUrl(
                'https://rebind.example.com/v1',
                false,
                static fn (): array => ['93.184.216.34', '10.0.0.1']
            );
            self::fail('Expected EndpointGuard to reject mixed private DNS result.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('restricted', strtolower($e->getMessage()));
        }

        // Unresolvable host must fail closed.
        try {
            EndpointGuard::validateUrl('https://missing.example.invalid/v1', false, static fn (): array => []);
            self::fail('Expected EndpointGuard to reject unresolvable host.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('resolved', strtolower($e->getMessage()));
        }
    }

    public function testEndpointGuardIsSafeIpCoversIpv4AndIpv6SpecialRanges(): void
    {
        self::assertTrue(EndpointGuard::isSafeIp('93.184.216.34'));
        self::assertTrue(EndpointGuard::isSafeIp('1.1.1.1'));
        self::assertTrue(EndpointGuard::isSafeIp('2606:2800:220:1:248:1893:25c8:1946'));

        foreach ([
            '',
            'not-an-ip',
            '0.0.0.0',
            '10.1.2.3',
            '100.64.0.1',
            '100.127.255.254',
            '127.0.0.1',
            '169.254.169.254',
            '172.16.0.1',
            '192.168.0.1',
            '198.18.0.1',
            '224.0.0.1',
            '::',
            '::1',
            'fe80::1',
            'fc00::1',
            'fd00::1234',
            '::ffff:127.0.0.1',
            '::ffff:93.184.216.34',
            '64:ff9b::10.0.0.1',
            'ff02::1',
            '2001:db8::1',
        ] as $ip) {
            self::assertFalse(EndpointGuard::isSafeIp($ip), 'Expected unsafe IP: ' . $ip);
        }
    }

    public function testSettingsBackwardCompatibilityScopeInheritanceAndMasking(): void
    {
        $defaultValues = [
            'blogarticle/assistant/enabled' => '1',
            'blogarticle/assistant/provider' => 'openai',
            'blogarticle/assistant/model' => 'gpt-4.1-mini',
            'blogarticle/assistant/api_key' => 'enc:sk-proj-secret-value-9876',
            'blogarticle/assistant/daily_request_limit' => '150',
            'blogarticle/assistant/max_output_tokens' => '4096',
        ];
        $websiteValues = [
            2 => [
                'blogarticle/assistant/provider' => 'anthropic',
                'blogarticle/assistant/model' => 'claude-sonnet-4-20250514',
                'blogarticle/assistant/api_key' => 'enc:sk-ant-override-5432',
            ],
            3 => [
                'blogarticle/assistant/enabled' => '0',
                'blogarticle/assistant/studio_enabled' => '0',
            ],
            4 => [
                'blogarticle/assistant/provider' => 'openai_compatible',
                'blogarticle/assistant/model' => 'meta-llama/Llama-3.3-70B-Instruct',
                'blogarticle/assistant/custom_endpoint' => 'http://insecure.example.com/v1',
                'blogarticle/assistant/api_key' => 'enc:short12',
                'blogarticle/assistant/daily_request_limit' => '99999',
                'blogarticle/assistant/max_output_tokens' => '50',
            ],
        ];

        $scope = new class ($defaultValues, $websiteValues) implements ScopeConfigInterface {
            public function __construct(private array $defaults, private array $websites)
            {
            }

            public function getValue($path, $scopeType = null, $scopeCode = null)
            {
                if ($scopeType === 'websites' && $scopeCode !== null) {
                    $wid = (int) $scopeCode;
                    if (array_key_exists($path, $this->websites[$wid] ?? [])) {
                        return $this->websites[$wid][$path];
                    }
                    return null;
                }
                return $this->defaults[$path] ?? null;
            }

            public function isSetFlag($path, $scopeType = null, $scopeCode = null)
            {
                return (bool) $this->getValue($path, $scopeType, $scopeCode);
            }
        };

        $encryptor = new class implements EncryptorInterface {
            public function encrypt($data)
            {
                return 'enc:' . (string) $data;
            }

            public function decrypt($data)
            {
                $value = (string) $data;
                return str_starts_with($value, 'enc:') ? substr($value, 4) : $value;
            }
        };

        // Verify 2-arg legacy construction and 0-arg methods.
        $legacySettings = new Settings($scope, $encryptor);
        self::assertTrue($legacySettings->enabled());
        self::assertSame('gpt-4.1-mini', $legacySettings->model());
        self::assertSame('sk-proj-secret-value-9876', $legacySettings->key());
        self::assertSame('••••9876', $legacySettings->keyHint());
        self::assertTrue($legacySettings->isStudioEnabled());
        self::assertSame(150, $legacySettings->dailyRequestLimit());
        self::assertSame(4096, $legacySettings->maxOutputTokens());

        // Website 2 overrides provider/model/key and inherits enabled + limits from Default.
        self::assertTrue($legacySettings->enabled(2));
        self::assertSame('anthropic', $legacySettings->provider(2));
        self::assertSame('claude-sonnet-4-20250514', $legacySettings->model(2));
        self::assertSame('••••5432', $legacySettings->keyHint(2));
        self::assertSame(150, $legacySettings->dailyRequestLimit(2));

        // Website 3 explicitly disables both AI and Studio.
        self::assertFalse($legacySettings->enabled(3));
        self::assertFalse($legacySettings->isStudioEnabled(3));

        // Website 4 has openai_compatible with invalid http:// endpoint -> not enabled; short key -> '••••'; limits clamped.
        self::assertFalse($legacySettings->enabled(4));
        self::assertSame('meta-llama/Llama-3.3-70B-Instruct', $legacySettings->model(4));
        self::assertSame('••••', $legacySettings->keyHint(4));
        self::assertSame(10000, $legacySettings->dailyRequestLimit(4));
        self::assertSame(256, $legacySettings->maxOutputTokens(4));

        $summary = $legacySettings->statusSummary(2);
        self::assertTrue($summary['enabled']);
        self::assertTrue($summary['configured']);
        self::assertSame('anthropic', $summary['provider']);
        self::assertSame('••••5432', $summary['key_hint']);
        self::assertStringNotContainsString('sk-ant', json_encode($summary, JSON_THROW_ON_ERROR));

        // Verify saveConfig encrypts key, scopes writes, and cleans config cache.
        $written = [];
        $cleaned = [];
        $writer = new class ($written) implements WriterInterface {
            public function __construct(private array &$written)
            {
            }

            public function save($path, $value, $scope = 'default', $scopeId = 0): void
            {
                $this->written[] = [$path, $value, $scope, $scopeId];
            }

            public function delete($path, $scope = 'default', $scopeId = 0): void
            {
            }
        };
        $cacheTypes = new class ($cleaned) implements TypeListInterface {
            public function __construct(private array &$cleaned)
            {
            }

            public function cleanType($typeCode): void
            {
                $this->cleaned[] = $typeCode;
            }
        };

        $writable = new Settings($scope, $encryptor, $writer, $cacheTypes);
        $writable->saveConfig([
            'provider' => 'gemini',
            'model' => 'gemini-2.5-flash',
            'api_key' => 'AIza-secret-key-4444',
            'daily_request_limit' => 250,
            'max_output_tokens' => 2048,
            'enabled' => true,
        ], 2);

        self::assertSame(['config'], $cleaned);
        self::assertContains(['blogarticle/assistant/api_key', 'enc:AIza-secret-key-4444', 'websites', 2], $written);
        self::assertContains(['blogarticle/assistant/provider', 'gemini', 'websites', 2], $written);
        self::assertContains(['blogarticle/assistant/enabled', '1', 'websites', 2], $written);
    }

    public function testOpenAiProviderCompletesJsonAndHidesSecretsOnFailure(): void
    {
        $curl = $this->createFakeCurl();
        $curl->status = 200;
        $curl->responseBody = json_encode([
            'status' => 'completed',
            'output' => [
                [
                    'type' => 'message',
                    'content' => [
                        ['type' => 'output_text', 'text' => "```json\n{\"summary\":\"Draft ready\",\"patch\":{\"title\":\"Guide\"},\"warnings\":[]}\n```"],
                    ],
                ],
            ],
            'usage' => ['input_tokens' => 120, 'output_tokens' => 45],
        ], JSON_THROW_ON_ERROR);

        $provider = new OpenAiProvider($this->createCurlFactory($curl));
        $creds = new ProviderCredentials('openai', 'gpt-4.1-mini', 'sk-secret-openai-9999', '', 2000, 100);
        $response = $provider->completeJson(new LlmRequest('Return JSON', '{"topic":"tea"}'), $creds);

        self::assertSame('https://api.openai.com/v1/responses', $curl->lastUri);
        self::assertSame(45, $curl->timeout);
        self::assertSame(5, $curl->options[CURLOPT_CONNECTTIMEOUT]);
        self::assertFalse($curl->options[CURLOPT_FOLLOWLOCATION]);
        self::assertSame('Bearer sk-secret-openai-9999', $curl->headers['Authorization']);
        $sent = json_decode($curl->lastBody, true, 64, JSON_THROW_ON_ERROR);
        self::assertFalse($sent['store']);
        self::assertSame('json_object', $sent['text']['format']['type']);
        self::assertSame('Draft ready', $response->data['summary']);
        self::assertSame(120, $response->inputTokens);
        self::assertSame(45, $response->outputTokens);

        // Non-2xx response must fail closed without leaking the API key or body.
        $curl->status = 401;
        $curl->responseBody = '{"error":"Invalid key sk-secret-openai-9999"}';
        try {
            $provider->completeJson(new LlmRequest('Return JSON', '{}'), $creds);
            self::fail('Expected RuntimeException on HTTP 401');
        } catch (\RuntimeException $e) {
            self::assertStringNotContainsString('sk-secret-openai-9999', $e->getMessage());
            self::assertStringContainsString('401', $e->getMessage());
        }

        $testFail = $provider->testConnection($creds);
        self::assertFalse($testFail->ok);
        self::assertSame(10, $curl->timeout);
        self::assertStringNotContainsString('sk-secret-openai-9999', $testFail->message);
    }

    public function testAnthropicProviderUsesCorrectHeadersAndParsesJson(): void
    {
        $curl = $this->createFakeCurl();
        $curl->status = 200;
        $curl->responseBody = json_encode([
            'content' => [
                ['type' => 'text', 'text' => '{"summary":"Claude ok","patch":{},"warnings":[]}'],
            ],
            'usage' => ['input_tokens' => 88, 'output_tokens' => 31],
        ], JSON_THROW_ON_ERROR);

        $provider = new AnthropicProvider($this->createCurlFactory($curl));
        $creds = new ProviderCredentials('anthropic', 'claude-sonnet-4-20250514', 'sk-ant-secret-1111');
        $res = $provider->completeJson(new LlmRequest('System prompt', '{"a":1}'), $creds);

        self::assertSame('https://api.anthropic.com/v1/messages', $curl->lastUri);
        self::assertSame('sk-ant-secret-1111', $curl->headers['x-api-key']);
        self::assertSame('2023-06-01', $curl->headers['anthropic-version']);
        self::assertFalse($curl->options[CURLOPT_FOLLOWLOCATION]);
        self::assertSame('Claude ok', $res->data['summary']);
        self::assertSame(88, $res->inputTokens);
        self::assertSame(31, $res->outputTokens);

        $testOk = $provider->testConnection($creds);
        self::assertTrue($testOk->ok);
        self::assertSame(200, $testOk->httpStatus);
    }

    public function testGeminiProviderSendsKeyOnlyInHeaderNeverInQueryString(): void
    {
        $curl = $this->createFakeCurl();
        $curl->status = 200;
        $curl->responseBody = json_encode([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['thought' => true, 'text' => 'internal reasoning'],
                            ['text' => '{"summary":"Gemini ok","patch":{"design_preset":"warm-linen"},"warnings":[]}'],
                        ],
                    ],
                ],
            ],
            'usageMetadata' => ['promptTokenCount' => 64, 'candidatesTokenCount' => 22],
        ], JSON_THROW_ON_ERROR);

        $provider = new GeminiProvider($this->createCurlFactory($curl));
        $creds = new ProviderCredentials('gemini', 'gemini-2.5-flash', 'AIza-secret-gemini-7777');
        $res = $provider->completeJson(new LlmRequest('System', '{"b":2}'), $creds);

        self::assertSame(
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent',
            $curl->lastUri
        );
        self::assertStringNotContainsString('AIza-secret-gemini-7777', $curl->lastUri);
        self::assertStringNotContainsString('key=', $curl->lastUri);
        self::assertSame('AIza-secret-gemini-7777', $curl->headers['x-goog-api-key']);
        $sent = json_decode($curl->lastBody, true, 64, JSON_THROW_ON_ERROR);
        self::assertSame('application/json', $sent['generationConfig']['responseMimeType']);
        self::assertSame('Gemini ok', $res->data['summary']);
        self::assertSame(64, $res->inputTokens);
        self::assertSame(22, $res->outputTokens);
    }

    public function testOpenAiCompatibleProviderGuardsEndpointAndAppendsPath(): void
    {
        $curl = $this->createFakeCurl();
        $curl->status = 200;
        $curl->responseBody = json_encode([
            'choices' => [
                ['message' => ['content' => '{"summary":"Compat ok","patch":{},"warnings":[]}']],
            ],
            'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 15],
        ], JSON_THROW_ON_ERROR);

        $provider = new OpenAiCompatibleProvider($this->createCurlFactory($curl));
        $provider->setDnsResolver(static fn (): array => ['93.184.216.34']);

        $creds = new ProviderCredentials(
            'openai_compatible',
            'meta-llama/Llama-3.3-70B-Instruct',
            'or-secret-key-2222',
            'https://openrouter.ai/api/v1'
        );
        $res = $provider->completeJson(new LlmRequest('System', '{"c":3}'), $creds);

        self::assertSame('https://openrouter.ai/api/v1/chat/completions', $curl->lastUri);
        self::assertSame('Bearer or-secret-key-2222', $curl->headers['Authorization']);
        $sent = json_decode($curl->lastBody, true, 64, JSON_THROW_ON_ERROR);
        self::assertSame('json_object', $sent['response_format']['type']);
        self::assertSame('Compat ok', $res->data['summary']);
        self::assertSame(40, $res->inputTokens);
        self::assertSame(15, $res->outputTokens);

        // Explicit /chat/completions path must not be double-appended.
        $explicitCreds = new ProviderCredentials(
            'openai_compatible',
            'llama-3',
            'or-secret-key-2222',
            'https://openrouter.ai/api/v1/chat/completions'
        );
        $provider->completeJson(new LlmRequest('System', '{}'), $explicitCreds);
        self::assertSame('https://openrouter.ai/api/v1/chat/completions', $curl->lastUri);

        // Private IP endpoint must fail SSRF check before any HTTP call.
        $badCreds = new ProviderCredentials(
            'openai_compatible',
            'llama-3',
            'or-secret-key-2222',
            'https://169.254.169.254/v1'
        );
        $testBad = $provider->testConnection($badCreds);
        self::assertFalse($testBad->ok);
        self::assertSame(0, $testBad->httpStatus);
    }

    public function testProviderRegistryAndCredentialDebugRedaction(): void
    {
        $factory = new CurlFactory();
        $custom = new class implements LlmProviderInterface {
            public function id(): string { return 'custom_llm'; }
            public function label(): string { return 'Custom LLM'; }
            public function completeJson(LlmRequest $request, ProviderCredentials $creds): LlmResponse
            {
                return new LlmResponse(['summary' => 'ok'], '{}', 'custom_llm', $creds->model);
            }
            public function testConnection(ProviderCredentials $creds): ConnectionTestResult
            {
                return new ConnectionTestResult(true, 'custom_llm', $creds->model, 1, 'ok', 200);
            }
        };

        $registry = new ProviderRegistry(
            new OpenAiProvider($factory),
            new AnthropicProvider($factory),
            new GeminiProvider($factory),
            new OpenAiCompatibleProvider($factory),
            [$custom]
        );

        self::assertSame(
            ['openai', 'anthropic', 'gemini', 'openai_compatible', 'custom_llm'],
            $registry->ids()
        );
        self::assertCount(5, $registry->all());
        self::assertSame('Anthropic Claude', $registry->get('anthropic')->label());
        self::assertSame('Custom LLM', $registry->get('custom_llm')->label());

        $creds = new ProviderCredentials('openai', 'gpt-4.1-mini', 'sk-never-leak-this-secret-8888');
        $debugInfo = $creds->__debugInfo();
        $debugDump = json_encode($debugInfo, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        self::assertSame('••••8888', $debugInfo['apiKey']);
        self::assertStringNotContainsString('sk-never-leak', $debugDump);
        self::assertStringContainsString('••••8888', $debugDump);

        $this->expectException(\InvalidArgumentException::class);
        $registry->get('unknown_provider');
    }
}
