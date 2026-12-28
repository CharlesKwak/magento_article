<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial\Studio;

use Magento\Framework\App\CacheInterface;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\Editorial\Agent\AgentRegistry;
use ThirdParty\BlogArticle\Model\Editorial\Provider\LlmRequest;
use ThirdParty\BlogArticle\Model\Editorial\Provider\ProviderRegistry;
use ThirdParty\BlogArticle\Model\Editorial\Settings;

/**
 * Coordinates BYOK provider selection, quota enforcement, context building, and agent patch normalization.
 */
class StudioOrchestrator
{
    public const SUPPORTED_STAGES = ['brief', 'sitemap', 'wireframe', 'design', 'publish'];
    public const SUPPORTED_LANGUAGES = ['English', 'Korean', 'Japanese', 'French', 'German', 'Spanish'];
    private const MAX_INSTRUCTION_CHARS = 2000;
    private const QUOTA_TTL_SECONDS = 90000;

    public function __construct(
        private Settings $settings,
        private ProviderRegistry $providers,
        private AgentRegistry $agents,
        private ContextBuilder $contextBuilder,
        private StoreManagerInterface $stores,
        private ?CacheInterface $cache = null
    ) {
    }

    /**
     * @param array<string, mixed> $request
     * @return array{
     *     agent: string,
     *     stage: string,
     *     action: string,
     *     summary: string,
     *     patch: array<string, mixed>,
     *     warnings: list<string>,
     *     usage: array<string, mixed>,
     *     mcp_used: list<array<string, mixed>>
     * }
     */
    public function run(array $request): array
    {
        if (($request['confirm'] ?? '') !== '1') {
            throw new \InvalidArgumentException('Explicit confirmation is required before sending data to an external AI provider.');
        }

        $storeId = filter_var($request['store_id'] ?? null, FILTER_VALIDATE_INT);
        if ($storeId === false || $storeId < 1) {
            throw new \InvalidArgumentException('Invalid store.');
        }
        $store = $this->stores->getStore($storeId);
        if (!$store || (method_exists($store, 'isActive') && !$store->isActive())) {
            throw new \InvalidArgumentException('Invalid or inactive store.');
        }
        $websiteId = method_exists($store, 'getWebsiteId') ? (int) $store->getWebsiteId() : 0;
        $scopeWebsiteId = $websiteId > 0 ? $websiteId : null;

        if (!$this->settings->enabled($scopeWebsiteId)) {
            throw new \InvalidArgumentException('AI provider is not enabled or configured for this website.');
        }
        $creds = $this->settings->credentials($scopeWebsiteId);
        if (!$creds->isConfigured()) {
            throw new \RuntimeException('Check the AI provider configuration.');
        }

        $agentId = is_string($request['agent'] ?? null) ? strtolower(trim($request['agent'])) : '';
        $agent = $this->agents->get($agentId);

        $stage = is_string($request['stage'] ?? null) ? strtolower(trim($request['stage'])) : '';
        if (!in_array($stage, self::SUPPORTED_STAGES, true) || !in_array($stage, $agent->stages(), true)) {
            throw new \InvalidArgumentException('Unsupported stage for the selected Studio agent.');
        }

        $action = is_string($request['action'] ?? null) && trim($request['action']) !== ''
            ? strtolower(trim($request['action']))
            : ($agent->actions()[0] ?? '');
        if (!in_array($action, $agent->actions(), true)) {
            throw new \InvalidArgumentException('Unsupported action for the selected Studio agent.');
        }

        $language = is_string($request['language'] ?? null) && trim($request['language']) !== ''
            ? trim($request['language'])
            : 'English';
        if (!in_array($language, self::SUPPORTED_LANGUAGES, true)) {
            throw new \InvalidArgumentException('Unsupported language.');
        }

        $instruction = $request['instruction'] ?? $request['prompt'] ?? '';
        if (!is_string($instruction) || mb_strlen($instruction, 'UTF-8') > self::MAX_INSTRUCTION_CHARS) {
            throw new \InvalidArgumentException('Editorial instruction is invalid or too long.');
        }

        $this->consumeDailyQuota($scopeWebsiteId, $creds->dailyRequestLimit);

        $built = $this->contextBuilder->build($request + ['store_id' => $storeId, 'website_id' => $scopeWebsiteId]);

        $systemPrompt = $agent->buildSystemPrompt($stage, $action, $language);
        $userPayload = [
            'stage' => $stage,
            'action' => $action,
            'language' => $language,
            'editor_goal' => trim($instruction),
            'context' => $built['context'],
        ];
        $userPrompt = json_encode($userPayload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $provider = $this->providers->get($creds->provider);
        $llmRequest = new LlmRequest($systemPrompt, $userPrompt, null, $creds->maxOutputTokens);
        $response = $provider->completeJson($llmRequest, $creds);

        $decoded = $response->data;
        $summary = is_string($decoded['summary'] ?? null)
            ? mb_substr(trim($decoded['summary']), 0, 1000, 'UTF-8')
            : '';
        $warnings = $this->mergeWarnings($built['warnings'], $decoded['warnings'] ?? []);
        $patch = $agent->normalizePatch($stage, $decoded);

        return [
            'agent' => $agent->id(),
            'stage' => $stage,
            'action' => $action,
            'summary' => $summary,
            'patch' => $patch,
            'warnings' => $warnings,
            'usage' => $response->usage(),
            'mcp_used' => $built['mcp_used'],
        ];
    }

    private function consumeDailyQuota(?int $websiteId, int $dailyLimit): void
    {
        if ($this->cache === null) {
            return;
        }
        $key = sprintf('blogarticle_studio_quota_%d_%s', $websiteId ?? 0, gmdate('Ymd'));
        $currentRaw = $this->cache->load($key);
        $current = is_numeric($currentRaw) ? (int) $currentRaw : 0;
        if ($current >= $dailyLimit) {
            throw new \InvalidArgumentException('Daily AI request limit reached for this website.');
        }
        $this->cache->save((string) ($current + 1), $key, ['BLOGARTICLE_STUDIO_QUOTA'], self::QUOTA_TTL_SECONDS);
    }

    /**
     * @param list<string> $contextWarnings
     * @return list<string>
     */
    private function mergeWarnings(array $contextWarnings, mixed $agentWarnings): array
    {
        $merged = $contextWarnings;
        if (is_array($agentWarnings)) {
            foreach (array_slice($agentWarnings, 0, 20) as $warning) {
                if (is_string($warning) && trim($warning) !== '') {
                    $merged[] = mb_substr(trim($warning), 0, 320, 'UTF-8');
                }
            }
        }
        return array_values(array_unique($merged));
    }
}
