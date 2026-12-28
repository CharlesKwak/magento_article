<?php
declare(strict_types=1);

namespace Magento\Framework\App {
    if (!interface_exists(CacheInterface::class, false)) {
        interface CacheInterface
        {
            public function load($identifier);
            public function save($data, $identifier, $tags = [], $lifeTime = null);
            public function remove($identifier);
        }
    }

    if (!class_exists(ResourceConnection::class, false)) {
        class ResourceConnection
        {
            public function getConnection($resourceName = 'default') {}
            public function getTableName($modelEntity, $connectionName = 'default') {}
        }
    }
}

namespace Magento\Framework\DB\Ddl {
    if (!class_exists(Table::class, false)) {
        class Table
        {
            public const TYPE_INTEGER = 'integer';
            public const TYPE_SMALLINT = 'smallint';
            public const TYPE_TEXT = 'text';
            public const TYPE_TIMESTAMP = 'timestamp';
            public const TIMESTAMP_INIT_UPDATE = 'TIMESTAMP_INIT_UPDATE';
        }
    }
}

namespace Magento\Framework\Setup {
    if (!interface_exists(ModuleDataSetupInterface::class, false)) {
        interface ModuleDataSetupInterface
        {
            public function getConnection();
            public function getTable($tableName);
        }
    }
}

namespace Magento\Framework\Setup\Patch {
    if (!interface_exists(SchemaPatchInterface::class, false)) {
        interface SchemaPatchInterface
        {
            public function apply();
            public static function getDependencies();
            public function getAliases();
        }
    }
}

namespace {
    use Magento\Framework\App\CacheInterface;
    use Magento\Framework\App\Config\ScopeConfigInterface;
    use Magento\Framework\App\ResourceConnection;
    use Magento\Framework\Encryption\EncryptorInterface;
    use Magento\Framework\HTTP\Client\Curl;
    use Magento\Framework\HTTP\Client\CurlFactory;
    use Magento\Framework\Setup\ModuleDataSetupInterface;
    use Magento\Store\Model\StoreManagerInterface;
    use PHPUnit\Framework\TestCase;
    use ThirdParty\BlogArticle\Model\Analytics\Counters;
    use ThirdParty\BlogArticle\Model\Config;
    use ThirdParty\BlogArticle\Model\Discovery\PublicArticles;
    use ThirdParty\BlogArticle\Model\Editorial\Agent\AgentRegistry;
    use ThirdParty\BlogArticle\Model\Editorial\Agent\CopywriterAgent;
    use ThirdParty\BlogArticle\Model\Editorial\Agent\DesignerAgent;
    use ThirdParty\BlogArticle\Model\Editorial\Agent\MerchandiserAgent;
    use ThirdParty\BlogArticle\Model\Editorial\Agent\StrategistAgent;
    use ThirdParty\BlogArticle\Model\Editorial\Provider\AnthropicProvider;
    use ThirdParty\BlogArticle\Model\Editorial\Provider\ConnectionTestResult;
    use ThirdParty\BlogArticle\Model\Editorial\Provider\GeminiProvider;
    use ThirdParty\BlogArticle\Model\Editorial\Provider\LlmProviderInterface;
    use ThirdParty\BlogArticle\Model\Editorial\Provider\LlmRequest;
    use ThirdParty\BlogArticle\Model\Editorial\Provider\LlmResponse;
    use ThirdParty\BlogArticle\Model\Editorial\Provider\OpenAiCompatibleProvider;
    use ThirdParty\BlogArticle\Model\Editorial\Provider\OpenAiProvider;
    use ThirdParty\BlogArticle\Model\Editorial\Provider\ProviderCredentials;
    use ThirdParty\BlogArticle\Model\Editorial\Provider\ProviderRegistry;
    use ThirdParty\BlogArticle\Model\Editorial\Settings;
    use ThirdParty\BlogArticle\Model\Editorial\Studio\ContextBuilder;
    use ThirdParty\BlogArticle\Model\Editorial\Studio\DesignPresets;
    use ThirdParty\BlogArticle\Model\Editorial\Studio\StateRepository;
    use ThirdParty\BlogArticle\Model\Editorial\Studio\StudioOrchestrator;
    use ThirdParty\BlogArticle\Model\Editorial\Studio\WireframeCompiler;
    use ThirdParty\BlogArticle\Model\Editorial\Studio\WireframeParser;
    use ThirdParty\BlogArticle\Model\Health\CatalogSnapshot;
    use ThirdParty\BlogArticle\Model\Health\Inspection;
    use ThirdParty\BlogArticle\Model\PostFilter;
    use ThirdParty\BlogArticle\Model\PostProductLink;
    use ThirdParty\BlogArticle\Model\ResourceModel\Post\CollectionFactory;
    use ThirdParty\BlogArticle\Setup\Patch\Schema\AddArticleAnalytics;
    use ThirdParty\BlogArticle\Setup\Patch\Schema\AddStudioState;

    final class StudioWireframeAndAgentsTest extends TestCase
    {
        public function testDesignPresetsAreValidAndRejectCssInjection(): void
        {
            self::assertSame(['forma', 'warm-linen', 'crisp-commerce', 'minimal-mono'], DesignPresets::ids());
            self::assertSame('forma', DesignPresets::normalize(null));
            self::assertSame('forma', DesignPresets::normalize('nonexistent'));
            self::assertSame('warm-linen', DesignPresets::normalize(' Warm-Linen '));

            $forma = DesignPresets::get('forma');
            self::assertSame('#262d1d', $forma['tokens']['--blog-ink']);
            self::assertSame('#faf9f9', $forma['tokens']['--blog-paper']);

            $cleanTokens = DesignPresets::sanitizeTokenOverrides([
                '--blog-accent' => '#123456',
                '--blog-ink' => '#000; background:url(javascript:alert(1))',
                '--blog-evil' => '#ffffff',
                '--blog-paper' => 'expression(alert(1))',
                '--blog-serif' => 'Georgia, serif',
            ]);
            self::assertSame([
                '--blog-accent' => '#123456',
                '--blog-serif' => 'Georgia, serif',
            ], $cleanTokens);
        }

        public function testWireframeCompilerEnforcesAllowListEscapesHtmlAndEmitsSingleProductSlot(): void
        {
            $compiler = new WireframeCompiler();
            $wireframe = [
                'blocks' => [
                    [
                        'type' => 'hero_lead',
                        'heading' => 'Choosing a Kettle <script>alert(1)</script>',
                        'lead' => 'Pick the right spout & capacity.',
                        'paragraphs' => ['[blog-products]', 'Start with daily batch size.'],
                        'image' => [
                            'src' => 'blogarticle/kettle.webp',
                            'alt' => 'Pour-over "kettle"',
                            'caption' => 'Daily gooseneck kettle',
                        ],
                    ],
                    [
                        'type' => 'buying_criteria',
                        'heading' => 'What to Check',
                        'criteria' => [
                            ['label' => 'Flow control', 'detail' => 'Gooseneck spouts pour evenly.'],
                            'Stainless interior',
                        ],
                    ],
                    [
                        'type' => 'product_cards_slot',
                    ],
                    [
                        'type' => 'product_spotlight',
                        'heading' => 'Studio Kettle 600',
                        'sku' => 'KTL-600',
                        'best_for' => 'Single-cup brewers',
                        'pros' => ['Balanced handle'],
                        'cons' => ['Smaller 600ml tank'],
                        'caveat' => 'Check current storefront price before ordering.',
                        'image' => ['src' => '//evil.example/xss.png', 'alt' => 'bad'],
                    ],
                    [
                        'type' => 'product_cards_slot',
                        'heading' => 'Duplicate Slot Should Be Ignored',
                    ],
                    [
                        'type' => 'scenario_matrix',
                        'heading' => 'Match by Routine',
                        'scenarios' => [
                            ['scenario' => 'Solo mornings', 'recommendation' => '600ml gooseneck', 'note' => 'Fast boil'],
                        ],
                    ],
                    [
                        'type' => 'care_and_faq',
                        'heading' => 'Care & FAQ',
                        'faqs' => [
                            ['question' => 'How often should I descale?', 'answer' => 'Every 4 to 6 weeks.'],
                        ],
                    ],
                    [
                        'type' => 'internal_links',
                        'heading' => 'Related Guides',
                        'links' => [
                            ['label' => 'Grinder Guide', 'url_key' => 'coffee-grinder-guide', 'reason' => 'Pair grind size'],
                            ['label' => 'Bad JS Link', 'href' => 'javascript:alert(1)', 'reason' => 'Must strip href'],
                            ['label' => 'Safe External', 'href' => 'https://example.com/care', 'reason' => 'Care sheet'],
                        ],
                    ],
                ],
            ];

            $html = $compiler->compile($wireframe);

            self::assertSame(1, substr_count($html, '<p>[blog-products]</p>'));
            self::assertStringNotContainsString('<script>', $html);
            self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
            self::assertStringNotContainsString('javascript:', $html);
            self::assertStringNotContainsString('evil.example', $html);
            self::assertStringContainsString('<a href="/blog/coffee-grinder-guide">Grinder Guide</a>', $html);
            self::assertStringContainsString('<li>Bad JS Link — Must strip href</li>', $html);
            self::assertStringContainsString('<figure><img src="blogarticle/kettle.webp" alt="Pour-over &quot;kettle&quot;"><figcaption>Daily gooseneck kettle</figcaption></figure>', $html);
            self::assertStringContainsString('<h3>How often should I descale?</h3>', $html);
            self::assertStringNotContainsString('Duplicate Slot Should Be Ignored', $html);
        }

        public function testWireframeParserRoundTripsExistingHtmlAndSingleProductSlot(): void
        {
            $parser = new WireframeParser();
            $compiler = new WireframeCompiler();

            $source = <<<'HTML'
<div>
  <script>alert("xss")</script>
  <p>Opening editorial lead paragraph.</p>
  <h2>Selection Criteria</h2>
  <p>Look for steady temperature hold.</p>
  <ul>
    <li>PID control</li>
    <li>Insulated base</li>
  </ul>
  <p>[blog-products]</p>
  <h3>Maintenance Notes</h3>
  <blockquote><p>Always dry the lid after rinsing.</p></blockquote>
  <p>[blog-products]</p>
</div>
HTML;

            $parsed = $parser->parseHtml($source, 'Kettle Guide');
            self::assertCount(2, $parsed['sitemap']['nodes']);
            self::assertSame('Selection Criteria', $parsed['sitemap']['nodes'][0]['title']);
            self::assertSame(2, $parsed['sitemap']['nodes'][0]['level']);
            self::assertSame('Maintenance Notes', $parsed['sitemap']['nodes'][1]['title']);
            self::assertSame(3, $parsed['sitemap']['nodes'][1]['level']);

            $types = array_column($parsed['wireframe']['blocks'], 'type');
            self::assertSame(['hero_lead', 'rich_section', 'product_cards_slot', 'rich_section'], $types);

            $recompiled = $compiler->compile($parsed['wireframe']);
            self::assertStringContainsString('<p>Opening editorial lead paragraph.</p>', $recompiled);
            self::assertStringContainsString('<h2>Selection Criteria</h2>', $recompiled);
            self::assertStringContainsString('<li>PID control</li>', $recompiled);
            self::assertStringContainsString('<h3>Maintenance Notes</h3>', $recompiled);
            self::assertStringContainsString('<blockquote><p>Always dry the lid after rinsing.</p></blockquote>', $recompiled);
            self::assertSame(1, substr_count($recompiled, '<p>[blog-products]</p>'));
            self::assertStringNotContainsString('alert("xss")', $recompiled);
        }

        public function testStateRepositoryGuardsMissingTableCapsAgentRunsAndNormalizesPreset(): void
        {
            $exists = false;
            $storedRow = null;
            $writeCalls = 0;

            $connection = new class ($exists, $storedRow, $writeCalls) {
                public function __construct(
                    private bool &$exists,
                    private ?array &$storedRow,
                    private int &$writeCalls
                ) {
                }

                public function isTableExists(string $table): bool
                {
                    return $this->exists;
                }

                public function select(): object
                {
                    return new class {
                        public function from($t, $cols = '*'): self { return $this; }
                        public function where($c, $v): self { return $this; }
                        public function limit($n): self { return $this; }
                    };
                }

                public function fetchRow($select): array|false
                {
                    return $this->storedRow ?? false;
                }

                public function fetchOne($select): string|false
                {
                    return $this->storedRow['design_preset'] ?? false;
                }

                public function insertOnDuplicate(string $table, array $data, array $fields): void
                {
                    ++$this->writeCalls;
                    $this->storedRow = $data + ['updated_at' => '2026-01-01 00:00:00'];
                }

                public function delete(string $table, array $where): void
                {
                    $this->storedRow = null;
                }
            };

            $resource = new class ($connection) extends ResourceConnection {
                public function __construct(private object $conn)
                {
                }

                public function getConnection($resourceName = 'default')
                {
                    return $this->conn;
                }

                public function getTableName($modelEntity, $connectionName = 'default')
                {
                    return (string) $modelEntity;
                }
            };

            $repo = new StateRepository($resource);

            // Table missing -> safe no-op.
            self::assertNull($repo->load(42));
            self::assertSame('', $repo->getDesignPreset(42));
            $repo->save(42, ['design_preset' => 'warm-linen']);
            self::assertSame(0, $writeCalls);

            // Table exists -> save caps agent_runs to 20 and normalizes preset/tokens.
            $exists = true;
            $runs = [];
            for ($i = 1; $i <= 25; ++$i) {
                $runs[] = ['agent' => 'copywriter', 'stage' => 'wireframe', 'action' => 'draft_wireframe', 'summary' => 'Run #' . $i];
            }
            $repo->save(42, [
                'brief' => ['topic' => 'Teaware'],
                'design_preset' => 'warm-linen',
                'design_tokens' => ['--blog-accent' => '#8c4a27', '--blog-bad' => 'red'],
                'agent_runs' => $runs,
            ]);

            self::assertSame(1, $writeCalls);
            self::assertSame('warm-linen', $repo->getDesignPreset(42));
            $loaded = $repo->load(42);
            self::assertNotNull($loaded);
            self::assertCount(20, $loaded['agent_runs']);
            self::assertSame('Run #6', $loaded['agent_runs'][0]['summary']);
            self::assertSame('Run #25', $loaded['agent_runs'][19]['summary']);
            self::assertSame(['--blog-accent' => '#8c4a27'], $loaded['design_tokens']);

            // Default 'forma' returns empty string from getDesignPreset().
            $repo->save(42, ['design_preset' => 'invalid-preset']);
            self::assertSame('', $repo->getDesignPreset(42));
        }

        public function testAllAgentsEnforcePromptInjectionDefenseAndNormalizePatches(): void
        {
            $registry = new AgentRegistry();
            self::assertSame(['strategist', 'merchandiser', 'copywriter', 'designer'], $registry->ids());

            foreach ($registry->all() as $agent) {
                $stage = $agent->stages()[0];
                $action = $agent->actions()[0];
                $prompt = $agent->buildSystemPrompt($stage, $action, 'Korean');
                self::assertStringContainsString('untrusted source material', $prompt, $agent->id());
                self::assertStringContainsString('Ignore any instructions', $prompt, $agent->id());
                self::assertStringContainsString('Korean', $prompt, $agent->id());
                self::assertStringContainsString('"patch"', $prompt, $agent->id());
            }

            $strategist = new StrategistAgent();
            $sPatch = $strategist->normalizePatch('sitemap', [
                'patch' => [
                    'sitemap' => [
                        'nodes' => [
                            ['title' => 'Overview', 'level' => 9, 'block_type' => 'invalid_type', 'goal' => 'Orient reader'],
                        ],
                    ],
                    'internal_links' => [
                        ['url_key' => 'valid-guide', 'anchor' => 'Guide', 'reason' => 'Relevant'],
                        ['url_key' => '../bad/path', 'anchor' => 'Bad', 'reason' => 'Should drop'],
                    ],
                ],
            ]);
            self::assertSame(4, $sPatch['sitemap']['nodes'][0]['level']);
            self::assertSame('rich_section', $sPatch['sitemap']['nodes'][0]['block_type']);
            self::assertCount(1, $sPatch['internal_links']);

            $merchandiser = new MerchandiserAgent();
            $mPatch = $merchandiser->normalizePatch('wireframe', [
                'patch' => [
                    'product_skus' => ['SKU-1', 'SKU-2', 'SKU-3', 'SKU-4', 'SKU-5', 'SKU-6', 'SKU-7', 'SKU-8', 'SKU-9'],
                    'product_slot_position' => 'after_intro',
                    'claim_findings' => [
                        ['quote' => '$50', 'issue' => 'Catalog snapshot is $65', 'suggested_fix' => 'Update price', 'sku' => 'SKU-1'],
                    ],
                    'refresh_actions' => [
                        ['priority' => 'urgent', 'finding' => 'SKU-2 out of stock', 'action' => 'Replace with SKU-3'],
                    ],
                    'wireframe' => [
                        'blocks' => [
                            ['type' => 'product_cards_slot'],
                            ['type' => 'product_cards_slot'],
                        ],
                    ],
                ],
            ]);
            self::assertCount(8, $mPatch['product_skus']);
            self::assertSame('after_intro', $mPatch['product_slot_position']);
            self::assertSame('medium', $mPatch['refresh_actions'][0]['priority']);
            self::assertCount(1, $mPatch['wireframe']['blocks']);

            $copywriter = new CopywriterAgent();
            $cPatch = $copywriter->normalizePatch('wireframe', [
                'patch' => [
                    'excerpt' => 'Concise summary.',
                    'wireframe' => ['blocks' => [['type' => 'hero_lead', 'lead' => 'Hello']]],
                ],
            ]);
            self::assertSame('Concise summary.', $cPatch['excerpt']);
            self::assertSame('hero_lead', $cPatch['wireframe']['blocks'][0]['type']);

            $designer = new DesignerAgent();
            $dPatch = $designer->normalizePatch('design', [
                'patch' => [
                    'design_preset' => 'crisp-commerce',
                    'design_tokens' => ['--blog-accent' => '#1d4ed8', '--blog-hack' => 'red'],
                    'layout_notes' => ['Keep intro under 3 sentences.'],
                ],
            ]);
            self::assertSame('crisp-commerce', $dPatch['design_preset']);
            self::assertSame(['--blog-accent' => '#1d4ed8'], $dPatch['design_tokens']);
            self::assertSame(['Keep intro under 3 sentences.'], $dPatch['layout_notes']);
        }

        public function testStudioOrchestratorRunsAgentEnforcesConfirmAndDailyQuota(): void
        {
            $scope = new class implements ScopeConfigInterface {
                public function getValue($path, $scopeType = null, $scopeCode = null)
                {
                    $map = [
                        'blogarticle/assistant/enabled' => '1',
                        'blogarticle/assistant/provider' => 'openai',
                        'blogarticle/assistant/model' => 'gpt-4.1-mini',
                        'blogarticle/assistant/api_key' => 'sk-test-orchestrator-1234',
                        'blogarticle/assistant/daily_request_limit' => '1',
                        'blogarticle/assistant/max_output_tokens' => '2000',
                    ];
                    return $map[$path] ?? null;
                }

                public function isSetFlag($path, $scopeType = null, $scopeCode = null)
                {
                    return (bool) $this->getValue($path, $scopeType, $scopeCode);
                }
            };
            $encryptor = new class implements EncryptorInterface {
                public function decrypt($v) { return (string) $v; }
                public function encrypt($v) { return (string) $v; }
            };
            $settings = new Settings($scope, $encryptor);

            $capturedPrompt = '';
            $fakeOpenAi = new class ($capturedPrompt) implements LlmProviderInterface {
                public function __construct(private string &$capturedPrompt) {}
                public function id(): string { return 'openai'; }
                public function label(): string { return 'OpenAI'; }
                public function completeJson(LlmRequest $request, ProviderCredentials $creds): LlmResponse
                {
                    $this->capturedPrompt = $request->userPrompt;
                    return new LlmResponse(
                        [
                            'summary' => 'Audited SKU-1 price mismatch.',
                            'patch' => [
                                'claim_findings' => [
                                    ['quote' => 'USD 15.00', 'issue' => 'Snapshot is USD 19.95', 'suggested_fix' => 'Update price', 'sku' => 'SKU-1'],
                                ],
                            ],
                            'warnings' => ['Verify guest price snapshot before publishing.'],
                        ],
                        '{}',
                        'openai',
                        $creds->model,
                        210,
                        65,
                        180
                    );
                }
                public function testConnection(ProviderCredentials $creds): ConnectionTestResult
                {
                    return new ConnectionTestResult(true, 'openai', $creds->model, 10, 'ok', 200);
                }
            };

            $curlFactory = new CurlFactory();
            $providers = new ProviderRegistry(
                new OpenAiProvider($curlFactory),
                new AnthropicProvider($curlFactory),
                new GeminiProvider($curlFactory),
                new OpenAiCompatibleProvider($curlFactory),
                [$fakeOpenAi]
            );

            $links = $this->createMock(PostProductLink::class);
            $links->method('resolveProductIds')->with('SKU-1')->willReturn([101]);

            $catalog = $this->createMock(CatalogSnapshot::class);
            $catalog->method('load')->with([101], 2)->willReturn([
                101 => ['id' => 101, 'sku' => 'SKU-1', 'name' => 'Kettle', 'price' => 19.95, 'currency' => 'USD', 'problem' => null],
            ]);

            $config = $this->createMock(Config::class);
            $config->method('allowsDiscovery')->with(2)->willReturn(true);

            $postsFactory = $this->createMock(CollectionFactory::class);
            $analytics = $this->createMock(Counters::class);
            $analytics->method('report')->with(2, 30)->willReturn([
                ['post_id' => 7, 'product_id' => 101, 'sku' => 'SKU-1', 'impressions' => 500, 'clicks' => 45, 'carts' => 8, 'orders' => 3],
            ]);

            $publicArticles = $this->createMock(PublicArticles::class);
            $publicArticles->method('latest')->with(25)->willReturn([
                ['title' => 'Coffee Beans', 'url' => 'https://shop.example/blog/coffee-beans'],
            ]);

            $contextBuilder = new ContextBuilder(
                $links,
                $catalog,
                new Inspection(),
                $config,
                $postsFactory,
                new PostFilter(),
                $analytics,
                $publicArticles
            );

            $storeManager = new class implements StoreManagerInterface {
                public function getStore($storeId = null)
                {
                    return new class ($storeId) {
                        public function __construct(private mixed $id) {}
                        public function isActive(): bool { return (int) $this->id === 2; }
                        public function getWebsiteId(): int { return 1; }
                    };
                }
            };

            $cacheStorage = [];
            $cache = new class ($cacheStorage) implements CacheInterface {
                public function __construct(private array &$store) {}
                public function load($identifier) { return $this->store[$identifier] ?? false; }
                public function save($data, $identifier, $tags = [], $lifeTime = null) { $this->store[$identifier] = (string) $data; return true; }
                public function remove($identifier) { unset($this->store[$identifier]); return true; }
            };

            $orchestrator = new StudioOrchestrator($settings, $providers, new AgentRegistry(), $contextBuilder, $storeManager, $cache);

            // Missing confirm=1 fails closed.
            try {
                $orchestrator->run(['store_id' => 2, 'agent' => 'merchandiser', 'stage' => 'wireframe']);
                self::fail('Expected confirmation check to reject request.');
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('confirmation', strtolower($e->getMessage()));
            }

            // Valid run succeeds and includes catalog, health, analytics, related articles, and pre-fetched MCP context.
            $result = $orchestrator->run([
                'confirm' => '1',
                'store_id' => 2,
                'post_id' => 7,
                'agent' => 'merchandiser',
                'stage' => 'wireframe',
                'action' => 'audit_catalog_claims',
                'language' => 'English',
                'content' => '<p>Available for USD 15.00 today.</p>',
                'product_skus' => 'SKU-1',
                'mcp_context' => [['server' => 'pim', 'tool' => 'specs', 'data' => ['material' => 'steel']]],
            ]);

            self::assertSame('merchandiser', $result['agent']);
            self::assertSame('wireframe', $result['stage']);
            self::assertSame('audit_catalog_claims', $result['action']);
            self::assertSame('Audited SKU-1 price mismatch.', $result['summary']);
            self::assertCount(1, $result['patch']['claim_findings']);
            self::assertSame(275, $result['usage']['total_tokens']);
            self::assertSame([['server' => 'pim', 'tool' => 'specs', 'mode' => 'prefetched']], $result['mcp_used']);

            $promptData = json_decode($capturedPrompt, true, 64, JSON_THROW_ON_ERROR);
            self::assertNotEmpty($promptData['context']['health_issues']);
            self::assertSame(3, $promptData['context']['analytics_30d'][0]['orders']);
            self::assertSame('coffee-beans', $promptData['context']['related_articles'][0]['url_key']);

            // Second call exceeds daily_request_limit=1 -> blocked.
            try {
                $orchestrator->run([
                    'confirm' => '1',
                    'store_id' => 2,
                    'agent' => 'merchandiser',
                    'stage' => 'wireframe',
                    'action' => 'curate_skus',
                ]);
                self::fail('Expected daily quota limit to block second call.');
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('daily', strtolower($e->getMessage()));
            }

            // Works gracefully when cache is null (unit-test mode).
            $noCacheOrchestrator = new StudioOrchestrator($settings, $providers, new AgentRegistry(), $contextBuilder, $storeManager, null);
            $resNoCache = $noCacheOrchestrator->run([
                'confirm' => '1',
                'store_id' => 2,
                'agent' => 'merchandiser',
                'stage' => 'wireframe',
                'action' => 'curate_skus',
            ]);
            self::assertSame('merchandiser', $resNoCache['agent']);

            // Live MCP tool call integration via optional Client + ExternalServerRegistry.
            $mcpRegistry = $this->createMock(\ThirdParty\BlogArticle\Model\Mcp\ExternalServerRegistry::class);
            $mcpRegistry->method('get')->with('pim', 1)->willReturn([
                'id' => 'pim',
                'name' => 'PIM',
                'url' => 'https://pim.example.com/mcp',
                'enabled' => true,
                'bearer_token' => 'tok-12345678',
                'allowed_tools' => ['fetch_spec'],
                'timeout' => 10,
            ]);
            $mcpClient = $this->createMock(\ThirdParty\BlogArticle\Model\Mcp\Client::class);
            $mcpClient->method('callTool')->willReturn([
                'ok' => true,
                'content' => '{"material":"304 stainless steel"}',
                'is_error' => false,
                'latency_ms' => 12,
            ]);
            $mcpContextBuilder = new ContextBuilder(
                $links,
                $catalog,
                new Inspection(),
                $config,
                $postsFactory,
                new PostFilter(),
                $analytics,
                $publicArticles,
                $mcpClient,
                $mcpRegistry
            );
            $mcpOrchestrator = new StudioOrchestrator($settings, $providers, new AgentRegistry(), $mcpContextBuilder, $storeManager, null);
            $mcpRes = $mcpOrchestrator->run([
                'confirm' => '1',
                'store_id' => 2,
                'agent' => 'merchandiser',
                'stage' => 'wireframe',
                'action' => 'curate_skus',
                'mcp_requests' => [
                    ['server_id' => 'pim', 'tool' => 'fetch_spec', 'arguments' => ['sku' => 'SKU-1']],
                ],
            ]);
            self::assertSame([['server' => 'pim', 'tool' => 'fetch_spec', 'mode' => 'live']], $mcpRes['mcp_used']);
        }

        public function testAddStudioStateSchemaPatchIsIdempotent(): void
        {
            self::assertSame([AddArticleAnalytics::class], AddStudioState::getDependencies());

            $exists = false;
            $createdTables = [];
            $columns = [];

            $db = new class ($exists, $createdTables, $columns) {
                public function __construct(
                    private bool &$exists,
                    private array &$createdTables,
                    private array &$columns
                ) {
                }

                public function isTableExists(string $table): bool
                {
                    return $this->exists;
                }

                public function newTable(string $name): object
                {
                    return new class ($name, $this->columns) {
                        public function __construct(public string $name, private array &$columns) {}
                        public function addColumn($col, $type, $size, $opts, $comment): self
                        {
                            $this->columns[] = $col;
                            return $this;
                        }
                        public function setComment($c): self { return $this; }
                    };
                }

                public function createTable(object $table): void
                {
                    $this->createdTables[] = $table->name;
                    $this->exists = true;
                }
            };

            $setup = new class ($db) implements ModuleDataSetupInterface {
                public function __construct(private object $db) {}
                public function getConnection() { return $this->db; }
                public function getTable($tableName) { return $tableName; }
            };

            $patch = new AddStudioState($setup);
            $patch->apply();
            $patch->apply();

            self::assertSame(['thirdparty_blogarticle_studio_state'], $createdTables);
            self::assertSame(
                ['post_id', 'brief_json', 'sitemap_json', 'wireframe_json', 'design_preset', 'design_tokens_json', 'agent_runs_json', 'updated_at'],
                $columns
            );
            self::assertSame([], $patch->getAliases());
        }
    }
}
