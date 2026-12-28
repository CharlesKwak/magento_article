<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial\Provider;

use ThirdParty\BlogArticle\Model\Editorial\Settings;

final class ProviderCredentials
{
    public function __construct(
        public readonly string $provider,
        public readonly string $model,
        public readonly string $apiKey,
        public readonly string $customEndpoint = '',
        public readonly int $maxOutputTokens = Settings::DEFAULT_MAX_OUTPUT_TOKENS,
        public readonly int $dailyRequestLimit = Settings::DEFAULT_DAILY_LIMIT
    ) {
    }

    public function hasKey(): bool
    {
        return $this->apiKey !== '' && !preg_match('/[\r\n]/', $this->apiKey);
    }

    public function keyHint(): string
    {
        return Settings::maskKey($this->apiKey);
    }

    public function isConfigured(): bool
    {
        if (!in_array($this->provider, Settings::PROVIDERS, true)
            || !Settings::isValidModel($this->model)
            || !$this->hasKey()
        ) {
            return false;
        }
        if ($this->provider === 'openai_compatible') {
            try {
                EndpointGuard::validateUrlSyntax($this->customEndpoint);
            } catch (\InvalidArgumentException) {
                return false;
            }
        }
        return true;
    }

    /**
     * Never leak API keys in var_dump, exception traces, or logs.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'provider' => $this->provider,
            'model' => $this->model,
            'apiKey' => $this->keyHint() !== '' ? $this->keyHint() : '[EMPTY]',
            'customEndpoint' => $this->customEndpoint,
            'maxOutputTokens' => $this->maxOutputTokens,
            'dailyRequestLimit' => $this->dailyRequestLimit,
        ];
    }
}
