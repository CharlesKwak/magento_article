<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Mcp;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;

/**
 * Configuration reader and Bearer token verifier for inbound/outbound MCP settings.
 */
class Settings
{
    public const PREFIX = 'blogarticle/mcp/';
    public const PATH_SERVER_ENABLED = self::PREFIX . 'server_enabled';
    public const PATH_SERVER_TOKEN = self::PREFIX . 'server_token';
    public const PATH_ALLOW_DRAFT_WRITES = self::PREFIX . 'allow_draft_writes';
    public const PATH_ALLOW_AGENT_TOOLS = self::PREFIX . 'allow_agent_tools';
    public const PATH_CLIENT_ENABLED = self::PREFIX . 'client_enabled';
    public const PATH_EXTERNAL_SERVERS = self::PREFIX . 'external_servers';

    public const SCOPE_DEFAULT = 'default';
    public const SCOPE_WEBSITES = 'websites';
    public const MIN_TOKEN_LENGTH = 16;

    public function __construct(
        private ScopeConfigInterface $scopeConfig,
        private EncryptorInterface $encryptor
    ) {
    }

    public function isServerEnabled(?int $websiteId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::PATH_SERVER_ENABLED,
            self::scopeTypeFor($websiteId),
            self::scopeCodeForRead($websiteId)
        );
    }

    public function serverToken(?int $websiteId = null): string
    {
        $raw = trim((string) $this->scopeConfig->getValue(
            self::PATH_SERVER_TOKEN,
            self::scopeTypeFor($websiteId),
            self::scopeCodeForRead($websiteId)
        ));
        if ($raw === '') {
            return '';
        }

        try {
            $decrypted = $this->encryptor->decrypt($raw);
        } catch (\Throwable) {
            return '';
        }

        return is_string($decrypted) ? trim($decrypted) : '';
    }

    public function serverTokenHint(?int $websiteId = null): string
    {
        return self::maskSecret($this->serverToken($websiteId));
    }

    public function allowDraftWrites(?int $websiteId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::PATH_ALLOW_DRAFT_WRITES,
            self::scopeTypeFor($websiteId),
            self::scopeCodeForRead($websiteId)
        );
    }

    public function allowAgentTools(?int $websiteId = null): bool
    {
        $raw = $this->scopeConfig->getValue(
            self::PATH_ALLOW_AGENT_TOOLS,
            self::scopeTypeFor($websiteId),
            self::scopeCodeForRead($websiteId)
        );
        if ($raw === null || $raw === '') {
            return true;
        }
        if (is_bool($raw)) {
            return $raw;
        }
        if (is_int($raw)) {
            return $raw !== 0;
        }
        $normalized = strtolower(trim((string) $raw));
        return !in_array($normalized, ['0', 'false', 'no', 'off'], true);
    }

    public function isClientEnabled(?int $websiteId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::PATH_CLIENT_ENABLED,
            self::scopeTypeFor($websiteId),
            self::scopeCodeForRead($websiteId)
        );
    }

    public function externalServersEncrypted(?int $websiteId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(
            self::PATH_EXTERNAL_SERVERS,
            self::scopeTypeFor($websiteId),
            self::scopeCodeForRead($websiteId)
        ));
    }

    /**
     * Constant-time verification of an HTTP Authorization: Bearer <token> header.
     */
    public function verifyBearerToken(string $authorizationHeader, ?int $websiteId = null): bool
    {
        $header = trim($authorizationHeader);
        if (!preg_match('/^Bearer[ \t]+([^\s\r\n]+)$/i', $header, $matches)) {
            return false;
        }

        $supplied = $matches[1];
        $configured = $this->serverToken($websiteId);
        if ($supplied === '' || strlen($configured) < self::MIN_TOKEN_LENGTH) {
            return false;
        }

        if (preg_match('/[\x00-\x1f\x7f]/', $configured) || preg_match('/[\x00-\x1f\x7f]/', $supplied)) {
            return false;
        }

        return hash_equals($configured, $supplied);
    }

    /**
     * Non-sensitive status summary safe for Admin UI responses.
     *
     * @return array{
     *   server_enabled: bool,
     *   server_token_configured: bool,
     *   server_token_hint: string,
     *   allow_draft_writes: bool,
     *   allow_agent_tools: bool,
     *   client_enabled: bool
     * }
     */
    public function statusSummary(?int $websiteId = null): array
    {
        $token = $this->serverToken($websiteId);

        return [
            'server_enabled' => $this->isServerEnabled($websiteId),
            'server_token_configured' => strlen($token) >= self::MIN_TOKEN_LENGTH,
            'server_token_hint' => self::maskSecret($token),
            'allow_draft_writes' => $this->allowDraftWrites($websiteId),
            'allow_agent_tools' => $this->allowAgentTools($websiteId),
            'client_enabled' => $this->isClientEnabled($websiteId),
        ];
    }

    public static function maskSecret(string $secret): string
    {
        $secret = trim($secret);
        if ($secret === '') {
            return '';
        }
        if (strlen($secret) <= 4) {
            return '••••';
        }

        return '••••' . substr($secret, -4);
    }

    public static function scopeTypeFor(?int $websiteId): string
    {
        return ($websiteId !== null && $websiteId > 0) ? self::SCOPE_WEBSITES : self::SCOPE_DEFAULT;
    }

    public static function scopeCodeForRead(?int $websiteId): ?int
    {
        return ($websiteId !== null && $websiteId > 0) ? $websiteId : null;
    }

    public static function scopeIdForWrite(?int $websiteId): int
    {
        return ($websiteId !== null && $websiteId > 0) ? $websiteId : 0;
    }
}
