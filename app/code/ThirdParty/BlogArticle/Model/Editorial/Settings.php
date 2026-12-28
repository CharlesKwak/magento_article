<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;
use ThirdParty\BlogArticle\Model\Editorial\Provider\EndpointGuard;
use ThirdParty\BlogArticle\Model\Editorial\Provider\ProviderCredentials;

class Settings
{
    public const PREFIX = 'blogarticle/assistant/';
    public const DEFAULT_PROVIDER = 'openai';
    public const PROVIDERS = ['openai', 'anthropic', 'gemini', 'openai_compatible'];
    public const DEFAULT_DAILY_LIMIT = 100;
    public const MIN_DAILY_LIMIT = 1;
    public const MAX_DAILY_LIMIT = 10000;
    public const DEFAULT_MAX_OUTPUT_TOKENS = 3000;
    public const MIN_MAX_OUTPUT_TOKENS = 256;
    public const MAX_MAX_OUTPUT_TOKENS = 16000;

    private const MODEL_PATTERN = '/^[a-zA-Z0-9][a-zA-Z0-9._:\/-]{0,120}$/D';

    public function __construct(
        private ScopeConfigInterface $scope,
        private EncryptorInterface $encryptor,
        private ?WriterInterface $configWriter = null,
        private ?TypeListInterface $cacheTypeList = null
    ) {
    }

    public function enabled(?int $websiteId = null): bool
    {
        if (!$this->readFlag('enabled', $websiteId)) {
            return false;
        }
        return $this->isConfigured($websiteId);
    }

    public function isStudioEnabled(?int $websiteId = null): bool
    {
        $raw = $this->readRaw('studio_enabled', $websiteId);
        if ($raw === null || trim((string) $raw) === '') {
            return true;
        }
        return !in_array(strtolower(trim((string) $raw)), ['0', 'false', 'no', 'off'], true);
    }

    public function provider(?int $websiteId = null): string
    {
        $raw = strtolower(trim((string) ($this->readRaw('provider', $websiteId) ?? '')));
        return in_array($raw, self::PROVIDERS, true) ? $raw : self::DEFAULT_PROVIDER;
    }

    public function customEndpoint(?int $websiteId = null): string
    {
        return trim((string) ($this->readRaw('custom_endpoint', $websiteId) ?? ''));
    }

    public function model(?int $websiteId = null): string
    {
        $name = trim((string) ($this->readRaw('model', $websiteId) ?? ''));
        return self::isValidModel($name) ? $name : '';
    }

    public function key(?int $websiteId = null): string
    {
        $raw = trim((string) ($this->readRaw('api_key', $websiteId) ?? ''));
        if ($raw === '') {
            return '';
        }
        return trim((string) $this->encryptor->decrypt($raw));
    }

    public function keyHint(?int $websiteId = null): string
    {
        return self::maskKey($this->key($websiteId));
    }

    public function dailyRequestLimit(?int $websiteId = null): int
    {
        $raw = $this->readRaw('daily_request_limit', $websiteId);
        if ($raw === null || !is_numeric($raw)) {
            return self::DEFAULT_DAILY_LIMIT;
        }
        return self::clampDailyLimit((int) $raw);
    }

    public function maxOutputTokens(?int $websiteId = null): int
    {
        $raw = $this->readRaw('max_output_tokens', $websiteId);
        if ($raw === null || !is_numeric($raw)) {
            return self::DEFAULT_MAX_OUTPUT_TOKENS;
        }
        return self::clampMaxOutputTokens((int) $raw);
    }

    public function credentials(?int $websiteId = null): ProviderCredentials
    {
        return new ProviderCredentials(
            $this->provider($websiteId),
            $this->model($websiteId),
            $this->key($websiteId),
            $this->customEndpoint($websiteId),
            $this->maxOutputTokens($websiteId),
            $this->dailyRequestLimit($websiteId)
        );
    }

    /**
     * @return array{
     *     enabled: bool,
     *     configured: bool,
     *     provider: string,
     *     model: string,
     *     custom_endpoint: string,
     *     key_hint: string,
     *     daily_request_limit: int,
     *     max_output_tokens: int
     * }
     */
    public function statusSummary(?int $websiteId = null): array
    {
        $provider = $this->provider($websiteId);
        return [
            'enabled' => $this->enabled($websiteId),
            'configured' => $this->isConfigured($websiteId),
            'provider' => $provider,
            'model' => $this->model($websiteId),
            'custom_endpoint' => $provider === 'openai_compatible' ? $this->customEndpoint($websiteId) : '',
            'key_hint' => $this->keyHint($websiteId),
            'daily_request_limit' => $this->dailyRequestLimit($websiteId),
            'max_output_tokens' => $this->maxOutputTokens($websiteId),
        ];
    }

    /**
     * Persist validated BYOK configuration at Default or Website scope.
     *
     * @param array<string, mixed> $values
     * @param callable(string): array<int, string>|null $dnsResolver
     */
    public function saveConfig(array $values, ?int $websiteId = null, ?callable $dnsResolver = null): void
    {
        if ($this->configWriter === null) {
            throw new \RuntimeException('Configuration writer is unavailable.');
        }

        $scope = ($websiteId !== null && $websiteId > 0)
            ? self::websitesScope()
            : self::defaultScope();
        $scopeId = ($websiteId !== null && $websiteId > 0) ? $websiteId : 0;

        $provider = array_key_exists('provider', $values)
            ? self::validateProvider((string) $values['provider'])
            : $this->provider($websiteId);

        $toWrite = [];
        if (array_key_exists('provider', $values)) {
            $toWrite['provider'] = $provider;
        }
        if (array_key_exists('model', $values)) {
            $model = trim((string) $values['model']);
            if ($model !== '' && !self::isValidModel($model)) {
                throw new \InvalidArgumentException('Invalid AI model identifier.');
            }
            $toWrite['model'] = $model;
        }
        if (array_key_exists('custom_endpoint', $values)) {
            $endpoint = trim((string) $values['custom_endpoint']);
            if ($provider === 'openai_compatible') {
                if ($endpoint !== '') {
                    $endpoint = EndpointGuard::validateUrl($endpoint, false, $dnsResolver);
                }
                $toWrite['custom_endpoint'] = $endpoint;
            } else {
                $toWrite['custom_endpoint'] = '';
            }
        }
        if (array_key_exists('daily_request_limit', $values) && $values['daily_request_limit'] !== '') {
            if (!is_numeric($values['daily_request_limit'])) {
                throw new \InvalidArgumentException('Daily request limit must be numeric.');
            }
            $toWrite['daily_request_limit'] = (string) self::clampDailyLimit((int) $values['daily_request_limit']);
        }
        if (array_key_exists('max_output_tokens', $values) && $values['max_output_tokens'] !== '') {
            if (!is_numeric($values['max_output_tokens'])) {
                throw new \InvalidArgumentException('Max output tokens must be numeric.');
            }
            $toWrite['max_output_tokens'] = (string) self::clampMaxOutputTokens((int) $values['max_output_tokens']);
        }
        if (array_key_exists('enabled', $values)) {
            $toWrite['enabled'] = $values['enabled'] ? '1' : '0';
        }
        if (array_key_exists('studio_enabled', $values)) {
            $toWrite['studio_enabled'] = $values['studio_enabled'] ? '1' : '0';
        }
        if (!empty($values['clear_api_key'])) {
            $toWrite['api_key'] = '';
        } elseif (array_key_exists('api_key', $values)) {
            $apiKey = trim((string) $values['api_key']);
            if ($apiKey !== '') {
                if (preg_match('/[\r\n]/', $apiKey)) {
                    throw new \InvalidArgumentException('API key must not contain newline characters.');
                }
                $toWrite['api_key'] = (string) $this->encryptor->encrypt($apiKey);
            }
        }

        foreach ($toWrite as $field => $val) {
            $this->configWriter->save(self::PREFIX . $field, $val, $scope, $scopeId);
        }
        $this->cacheTypeList?->cleanType('config');
    }

    public static function isValidModel(string $model): bool
    {
        return $model !== '' && (bool) preg_match(self::MODEL_PATTERN, $model);
    }

    public static function validateProvider(string $provider): string
    {
        $normalized = strtolower(trim($provider));
        if (!in_array($normalized, self::PROVIDERS, true)) {
            throw new \InvalidArgumentException('Unsupported AI provider.');
        }
        return $normalized;
    }

    public static function maskKey(string $key): string
    {
        $key = trim($key);
        if ($key === '') {
            return '';
        }
        if (strlen($key) >= 8) {
            return '••••' . substr($key, -4);
        }
        return '••••';
    }

    public static function clampDailyLimit(int $value): int
    {
        return max(self::MIN_DAILY_LIMIT, min(self::MAX_DAILY_LIMIT, $value));
    }

    public static function clampMaxOutputTokens(int $value): int
    {
        return max(self::MIN_MAX_OUTPUT_TOKENS, min(self::MAX_MAX_OUTPUT_TOKENS, $value));
    }

    public static function websitesScope(): string
    {
        return defined(ScopeInterface::class . '::SCOPE_WEBSITES')
            ? (string) constant(ScopeInterface::class . '::SCOPE_WEBSITES')
            : 'websites';
    }

    public static function defaultScope(): string
    {
        return defined(ScopeConfigInterface::class . '::SCOPE_TYPE_DEFAULT')
            ? (string) constant(ScopeConfigInterface::class . '::SCOPE_TYPE_DEFAULT')
            : 'default';
    }

    private function isConfigured(?int $websiteId): bool
    {
        if ($this->model($websiteId) === '' || trim((string) ($this->readRaw('api_key', $websiteId) ?? '')) === '') {
            return false;
        }
        if ($this->provider($websiteId) === 'openai_compatible') {
            $endpoint = $this->customEndpoint($websiteId);
            if ($endpoint === '') {
                return false;
            }
            try {
                EndpointGuard::validateUrlSyntax($endpoint);
            } catch (\InvalidArgumentException) {
                return false;
            }
        }
        return true;
    }

    private function readRaw(string $field, ?int $websiteId): mixed
    {
        $path = self::PREFIX . $field;
        if ($websiteId !== null && $websiteId > 0) {
            $val = $this->scope->getValue($path, self::websitesScope(), $websiteId);
            if ($val !== null) {
                return $val;
            }
        }
        return $this->scope->getValue($path);
    }

    private function readFlag(string $field, ?int $websiteId): bool
    {
        $path = self::PREFIX . $field;
        if ($websiteId !== null && $websiteId > 0) {
            $raw = $this->scope->getValue($path, self::websitesScope(), $websiteId);
            if ($raw !== null) {
                return (bool) $raw;
            }
        }
        return $this->scope->isSetFlag($path);
    }
}
