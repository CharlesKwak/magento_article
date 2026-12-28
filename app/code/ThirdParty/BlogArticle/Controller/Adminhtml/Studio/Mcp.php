<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Adminhtml\Studio;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\Mcp\Client;
use ThirdParty\BlogArticle\Model\Mcp\ExternalServerRegistry;
use ThirdParty\BlogArticle\Model\Mcp\Settings;

/**
 * Admin AJAX controller for managing inbound MCP server settings, bearer tokens,
 * and outbound external MCP server connections.
 */
class Mcp extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'ThirdParty_BlogArticle::config';
    public const MIN_SAVED_TOKEN_LENGTH = 24;

    public function __construct(
        Action\Context $context,
        private JsonFactory $jsonFactory,
        private Settings $settings,
        private ExternalServerRegistry $registry,
        private Client $client,
        private WriterInterface $configWriter,
        private EncryptorInterface $encryptor,
        private ?TypeListInterface $cacheTypeList = null,
        private ?ReinitableConfigInterface $reinitableConfig = null,
        private ?StoreManagerInterface $storeManager = null
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed(): bool
    {
        return parent::_isAllowed() || $this->_authorization->isAllowed('ThirdParty_BlogArticle::mcp');
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $result->setHeader('Cache-Control', 'no-store', true);
        $result->setHeader('X-Content-Type-Options', 'nosniff', true);

        try {
            $params = $this->extractParams();
            $action = strtolower(trim((string) ($params['action'] ?? 'status')));
            $websiteId = $this->resolveWebsiteId($params['website_id'] ?? null);

            return match ($action) {
                'status' => $result->setData($this->handleStatus($websiteId)),
                'save_inbound' => $result->setData($this->handleSaveInbound($params, $websiteId)),
                'generate_token' => $result->setData($this->handleGenerateToken($websiteId)),
                'save_server' => $result->setData($this->handleSaveServer($params, $websiteId)),
                'delete_server' => $this->handleDeleteServer($result, $params, $websiteId),
                'test_server' => $this->handleTestServer($result, $params, $websiteId),
                default => $result->setHttpResponseCode(422)->setData([
                    'ok' => false,
                    'error' => 'Unsupported MCP action.',
                ]),
            };
        } catch (\InvalidArgumentException $error) {
            return $result->setHttpResponseCode(422)->setData([
                'ok' => false,
                'error' => $error->getMessage(),
            ]);
        } catch (\Throwable) {
            return $result->setHttpResponseCode(500)->setData([
                'ok' => false,
                'error' => 'MCP operation failed.',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function handleStatus(?int $websiteId): array
    {
        return [
            'ok' => true,
            'status' => $this->settings->statusSummary($websiteId),
            'servers' => $this->registry->listMasked($websiteId),
            'endpoint_url' => $this->buildInboundEndpointUrl($websiteId),
            'stdio_command' => $websiteId !== null && $websiteId > 0
                ? sprintf('php bin/magento blogarticle:mcp:serve --website=%d', $websiteId)
                : 'php bin/magento blogarticle:mcp:serve',
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function handleSaveInbound(array $params, ?int $websiteId): array
    {
        $scope = Settings::scopeTypeFor($websiteId);
        $scopeId = Settings::scopeIdForWrite($websiteId);

        $flagMap = [
            'server_enabled' => Settings::PATH_SERVER_ENABLED,
            'allow_draft_writes' => Settings::PATH_ALLOW_DRAFT_WRITES,
            'allow_agent_tools' => Settings::PATH_ALLOW_AGENT_TOOLS,
            'client_enabled' => Settings::PATH_CLIENT_ENABLED,
        ];

        foreach ($flagMap as $field => $configPath) {
            if (array_key_exists($field, $params)) {
                $flag = $this->normalizeBool($params[$field]) ? '1' : '0';
                $this->configWriter->save($configPath, $flag, $scope, $scopeId);
            }
        }

        $rawToken = is_string($params['server_token'] ?? null) ? trim($params['server_token']) : '';
        $clearToken = !empty($params['clear_token']) && $this->normalizeBool($params['clear_token']);

        if ($rawToken !== '') {
            if (strlen($rawToken) < self::MIN_SAVED_TOKEN_LENGTH || strlen($rawToken) > 512) {
                throw new \InvalidArgumentException(
                    sprintf('Bearer token must be between %d and 512 characters.', self::MIN_SAVED_TOKEN_LENGTH)
                );
            }
            if (preg_match('/[\s\x00-\x1f\x7f]/', $rawToken)) {
                throw new \InvalidArgumentException('Bearer token must not contain whitespace or control characters.');
            }
            $this->configWriter->save(
                Settings::PATH_SERVER_TOKEN,
                $this->encryptor->encrypt($rawToken),
                $scope,
                $scopeId
            );
        } elseif ($clearToken) {
            $this->configWriter->save(Settings::PATH_SERVER_TOKEN, '', $scope, $scopeId);
        }

        $this->refreshConfigCache();

        return [
            'ok' => true,
            'status' => $this->settings->statusSummary($websiteId),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function handleGenerateToken(?int $websiteId): array
    {
        $token = bin2hex(random_bytes(24));
        $scope = Settings::scopeTypeFor($websiteId);
        $scopeId = Settings::scopeIdForWrite($websiteId);

        $this->configWriter->save(
            Settings::PATH_SERVER_TOKEN,
            $this->encryptor->encrypt($token),
            $scope,
            $scopeId
        );
        $this->refreshConfigCache();

        return [
            'ok' => true,
            'generated_token' => $token,
            'status' => $this->settings->statusSummary($websiteId),
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function handleSaveServer(array $params, ?int $websiteId): array
    {
        $serverData = $this->extractServerPayload($params);
        $saved = $this->registry->upsert($serverData, $websiteId);

        return [
            'ok' => true,
            'server' => $saved,
            'servers' => $this->registry->listMasked($websiteId),
        ];
    }

    /**
     * @param array<string, mixed> $params
     */
    private function handleDeleteServer(Json $result, array $params, ?int $websiteId): Json
    {
        $serverId = trim((string) ($params['server_id'] ?? $params['id'] ?? ''));
        if ($serverId === '') {
            throw new \InvalidArgumentException('server_id is required.');
        }

        $deleted = $this->registry->delete($serverId, $websiteId);
        if (!$deleted) {
            return $result->setHttpResponseCode(404)->setData([
                'ok' => false,
                'error' => 'External MCP server not found.',
            ]);
        }

        return $result->setData([
            'ok' => true,
            'deleted' => true,
            'servers' => $this->registry->listMasked($websiteId),
        ]);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function handleTestServer(Json $result, array $params, ?int $websiteId): Json
    {
        $serverPayload = $this->extractServerPayload($params);
        $serverId = trim((string) ($params['server_id'] ?? $serverPayload['id'] ?? ''));

        $candidate = [];
        if ($serverId !== '') {
            $existing = $this->registry->get($serverId, $websiteId);
            if ($existing !== null) {
                $candidate = $existing;
            } elseif (empty($serverPayload['url'])) {
                return $result->setHttpResponseCode(404)->setData([
                    'ok' => false,
                    'error' => 'External MCP server not found.',
                ]);
            }
        }

        if (isset($serverPayload['url']) && is_string($serverPayload['url']) && trim($serverPayload['url']) !== '') {
            $candidate['url'] = trim($serverPayload['url']);
        }
        if (isset($serverPayload['bearer_token']) && is_string($serverPayload['bearer_token'])
            && trim($serverPayload['bearer_token']) !== ''
        ) {
            $candidate['bearer_token'] = trim($serverPayload['bearer_token']);
        }
        if (array_key_exists('timeout', $serverPayload) && $serverPayload['timeout'] !== '' && $serverPayload['timeout'] !== null) {
            $candidate['timeout'] = $serverPayload['timeout'];
        }

        if (empty($candidate['url'])) {
            throw new \InvalidArgumentException('Provide a saved server_id or a candidate HTTPS url to test.');
        }

        $report = $this->client->testAndDiscover($candidate);

        return $result->setData([
            'ok' => $report['ok'],
            'result' => $report,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function extractParams(): array
    {
        $request = $this->getRequest();
        $post = method_exists($request, 'getPostValue') ? (array) $request->getPostValue() : [];

        if ($post === [] && method_exists($request, 'getContent')) {
            $raw = trim((string) $request->getContent());
            if ($raw !== '' && str_starts_with($raw, '{')) {
                try {
                    $decoded = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
                    if (is_array($decoded)) {
                        return $decoded;
                    }
                } catch (\JsonException) {
                    throw new \InvalidArgumentException('Invalid JSON request payload.');
                }
            }
        }

        return $post;
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function extractServerPayload(array $params): array
    {
        if (isset($params['server']) && is_array($params['server'])) {
            return $params['server'];
        }
        if (isset($params['server']) && is_string($params['server']) && trim($params['server']) !== '') {
            try {
                $decoded = json_decode($params['server'], true, 32, JSON_THROW_ON_ERROR);
                if (is_array($decoded)) {
                    return $decoded;
                }
            } catch (\JsonException) {
                throw new \InvalidArgumentException('Invalid server JSON payload.');
            }
        }

        $fields = ['id', 'name', 'url', 'enabled', 'bearer_token', 'keep_token', 'clear_token', 'allowed_tools', 'timeout'];
        $payload = [];
        foreach ($fields as $field) {
            if (array_key_exists($field, $params)) {
                $payload[$field] = $params[$field];
            }
        }

        return $payload;
    }

    private function resolveWebsiteId(mixed $value): ?int
    {
        if ($value === null || $value === '' || $value === 0 || $value === '0') {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            throw new \InvalidArgumentException('Invalid website_id.');
        }

        return (int) $id;
    }

    private function normalizeBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value !== 0;
        }
        $normalized = strtolower(trim((string) $value));
        return !in_array($normalized, ['', '0', 'false', 'no', 'off'], true);
    }

    private function refreshConfigCache(): void
    {
        $this->cacheTypeList?->cleanType('config');
        $this->reinitableConfig?->reinit();
    }

    private function buildInboundEndpointUrl(?int $websiteId): string
    {
        $path = '/blog/mcp/endpoint';
        if ($this->storeManager === null) {
            return $path;
        }

        try {
            $store = null;
            if ($websiteId !== null && $websiteId > 0 && method_exists($this->storeManager, 'getWebsite')) {
                $website = $this->storeManager->getWebsite($websiteId);
                if (is_object($website) && method_exists($website, 'getDefaultStore')) {
                    $store = $website->getDefaultStore();
                }
            }
            if ($store === null && method_exists($this->storeManager, 'getDefaultStoreView')) {
                $store = $this->storeManager->getDefaultStoreView();
            }
            if ($store === null && method_exists($this->storeManager, 'getStore')) {
                $store = $this->storeManager->getStore();
            }
            if (is_object($store) && method_exists($store, 'getBaseUrl')) {
                $base = rtrim((string) $store->getBaseUrl(), '/');
                if ($base !== '') {
                    return $base . $path;
                }
            }
        } catch (\Throwable) {
            // Fall back to relative path when store context is unavailable.
        }

        return $path;
    }
}
