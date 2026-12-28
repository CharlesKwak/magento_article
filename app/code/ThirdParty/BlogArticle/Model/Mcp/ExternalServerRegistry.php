<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Mcp;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use ThirdParty\BlogArticle\Model\Editorial\Provider\EndpointGuard;

/**
 * Encrypted registry for merchant-configured external Streamable HTTP MCP servers.
 */
class ExternalServerRegistry
{
    public const MAX_SERVERS = 10;
    public const MAX_ALLOWED_TOOLS = 32;
    public const MIN_TIMEOUT = 3;
    public const MAX_TIMEOUT = 30;
    public const DEFAULT_TIMEOUT = 12;

    private const ID_PATTERN = '/^[a-z0-9][a-z0-9_-]{0,47}$/D';
    private const TOOL_PATTERN = '/^[a-zA-Z0-9._:-]{1,100}$/D';

    public function __construct(
        private Settings $settings,
        private WriterInterface $configWriter,
        private EncryptorInterface $encryptor,
        private ?TypeListInterface $cacheTypeList = null,
        private ?ReinitableConfigInterface $reinitableConfig = null
    ) {
    }

    /**
     * Return all configured servers including decrypted bearer tokens (internal use only).
     *
     * @return list<array<string, mixed>>
     */
    public function listRaw(?int $websiteId = null): array
    {
        $encrypted = $this->settings->externalServersEncrypted($websiteId);
        if ($encrypted === '') {
            return [];
        }

        try {
            $decrypted = $this->encryptor->decrypt($encrypted);
            if (!is_string($decrypted) || trim($decrypted) === '') {
                return [];
            }
            $decoded = json_decode($decrypted, true, 32, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return [];
        }

        if (!is_array($decoded)) {
            return [];
        }

        $servers = [];
        foreach ($decoded as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $id = trim((string) ($entry['id'] ?? ''));
            $name = trim((string) ($entry['name'] ?? ''));
            $url = trim((string) ($entry['url'] ?? ''));
            if (!preg_match(self::ID_PATTERN, $id) || $name === '' || $url === '') {
                continue;
            }
            $servers[] = [
                'id' => $id,
                'name' => $name,
                'url' => $url,
                'enabled' => !empty($entry['enabled']),
                'bearer_token' => is_string($entry['bearer_token'] ?? null) ? trim($entry['bearer_token']) : '',
                'allowed_tools' => $this->filterStoredTools($entry['allowed_tools'] ?? []),
                'timeout' => $this->clampTimeout($entry['timeout'] ?? self::DEFAULT_TIMEOUT),
            ];
            if (count($servers) >= self::MAX_SERVERS) {
                break;
            }
        }

        return $servers;
    }

    /**
     * Return all configured servers with secrets removed and replaced by masked hints.
     *
     * @return list<array<string, mixed>>
     */
    public function listMasked(?int $websiteId = null): array
    {
        return array_map(fn (array $server): array => $this->maskServer($server), $this->listRaw($websiteId));
    }

    /**
     * Look up a single raw server configuration by ID.
     *
     * @return array<string, mixed>|null
     */
    public function get(string $serverId, ?int $websiteId = null): ?array
    {
        $serverId = trim($serverId);
        if (!preg_match(self::ID_PATTERN, $serverId)) {
            return null;
        }

        foreach ($this->listRaw($websiteId) as $server) {
            if ($server['id'] === $serverId) {
                return $server;
            }
        }

        return null;
    }

    /**
     * Validate and create or update an external MCP server entry; returns the masked entry.
     *
     * @param array<string, mixed> $serverData
     * @param callable(string): array<int, string>|null $dnsResolver Optional resolver for deterministic tests.
     * @return array<string, mixed>
     */
    public function upsert(array $serverData, ?int $websiteId = null, ?callable $dnsResolver = null): array
    {
        $servers = $this->listRaw($websiteId);
        $name = $this->normalizeName($serverData['name'] ?? null);
        $rawId = is_string($serverData['id'] ?? null) ? trim($serverData['id']) : '';

        $existingIndex = null;
        if ($rawId !== '') {
            if (!preg_match(self::ID_PATTERN, $rawId)) {
                throw new \InvalidArgumentException(
                    'Server ID must be 1-48 lowercase alphanumeric characters, hyphens, or underscores.'
                );
            }
            $id = $rawId;
            foreach ($servers as $index => $existing) {
                if ($existing['id'] === $id) {
                    $existingIndex = $index;
                    break;
                }
            }
        } else {
            $id = $this->generateUniqueId($name, $servers);
        }

        if ($existingIndex === null && count($servers) >= self::MAX_SERVERS) {
            throw new \InvalidArgumentException(
                sprintf('A maximum of %d external MCP servers can be configured.', self::MAX_SERVERS)
            );
        }

        $url = $this->validateUrl($serverData['url'] ?? null, $dnsResolver);
        $enabled = $this->normalizeBool($serverData['enabled'] ?? true);
        $allowedTools = $this->normalizeAllowedTools($serverData['allowed_tools'] ?? []);
        $timeout = $this->clampTimeout($serverData['timeout'] ?? self::DEFAULT_TIMEOUT);

        $existingToken = $existingIndex !== null ? (string) ($servers[$existingIndex]['bearer_token'] ?? '') : '';
        $keepToken = array_key_exists('keep_token', $serverData)
            ? $this->normalizeBool($serverData['keep_token'])
            : ($existingIndex !== null);
        $clearToken = !empty($serverData['clear_token']);

        $incomingToken = is_string($serverData['bearer_token'] ?? null) ? trim($serverData['bearer_token']) : '';
        if ($incomingToken !== '') {
            if (preg_match('/[\x00-\x1f\x7f]/', $incomingToken) || strlen($incomingToken) > 4096) {
                throw new \InvalidArgumentException('Bearer token contains invalid characters or exceeds length limit.');
            }
            $token = $incomingToken;
        } elseif ($clearToken || !$keepToken) {
            $token = '';
        } else {
            $token = $existingToken;
        }

        $record = [
            'id' => $id,
            'name' => $name,
            'url' => $url,
            'enabled' => $enabled,
            'bearer_token' => $token,
            'allowed_tools' => $allowedTools,
            'timeout' => $timeout,
        ];

        if ($existingIndex !== null) {
            $servers[$existingIndex] = $record;
        } else {
            $servers[] = $record;
        }

        $this->persist($servers, $websiteId);

        return $this->maskServer($record);
    }

    /**
     * Delete an external MCP server by ID.
     */
    public function delete(string $serverId, ?int $websiteId = null): bool
    {
        $serverId = trim($serverId);
        if (!preg_match(self::ID_PATTERN, $serverId)) {
            return false;
        }

        $servers = $this->listRaw($websiteId);
        $remaining = [];
        $deleted = false;
        foreach ($servers as $server) {
            if ($server['id'] === $serverId) {
                $deleted = true;
                continue;
            }
            $remaining[] = $server;
        }

        if (!$deleted) {
            return false;
        }

        $this->persist($remaining, $websiteId);

        return true;
    }

    /**
     * @param list<array<string, mixed>> $servers
     */
    private function persist(array $servers, ?int $websiteId): void
    {
        $json = json_encode(
            array_values($servers),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
        $encrypted = $this->encryptor->encrypt($json);

        $this->configWriter->save(
            Settings::PATH_EXTERNAL_SERVERS,
            $encrypted,
            Settings::scopeTypeFor($websiteId),
            Settings::scopeIdForWrite($websiteId)
        );
        $this->cacheTypeList?->cleanType('config');
        $this->reinitableConfig?->reinit();
    }

    /**
     * @param array<string, mixed> $server
     * @return array<string, mixed>
     */
    private function maskServer(array $server): array
    {
        $token = (string) ($server['bearer_token'] ?? '');

        return [
            'id' => (string) $server['id'],
            'name' => (string) $server['name'],
            'url' => (string) $server['url'],
            'enabled' => (bool) $server['enabled'],
            'has_token' => $token !== '',
            'token_hint' => Settings::maskSecret($token),
            'allowed_tools' => array_values((array) ($server['allowed_tools'] ?? [])),
            'timeout' => (int) ($server['timeout'] ?? self::DEFAULT_TIMEOUT),
        ];
    }

    private function normalizeName(mixed $value): string
    {
        if (!is_string($value)) {
            throw new \InvalidArgumentException('Server name is required.');
        }
        $name = trim(preg_replace('/[\x00-\x1f\x7f]+/', ' ', $value) ?? '');
        $length = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
        if ($length < 1 || $length > 80) {
            throw new \InvalidArgumentException('Server name must be between 1 and 80 characters.');
        }

        return $name;
    }

    /**
     * @param callable(string): array<int, string>|null $dnsResolver
     */
    private function validateUrl(mixed $value, ?callable $dnsResolver = null): string
    {
        if (!is_string($value) || trim($value) === '') {
            throw new \InvalidArgumentException('Server URL is required.');
        }

        $url = trim($value);
        $validated = EndpointGuard::validateUrl($url, false, $dnsResolver);
        if (!str_starts_with(strtolower($validated), 'https://')) {
            throw new \InvalidArgumentException('External MCP server URL must use HTTPS.');
        }

        return $validated;
    }

    /**
     * @return list<string>
     */
    private function normalizeAllowedTools(mixed $value): array
    {
        if ($value === null || $value === '' || $value === []) {
            return [];
        }

        if (is_string($value)) {
            $items = preg_split('/[\s,;]+/', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        } elseif (is_array($value)) {
            $items = $value;
        } else {
            throw new \InvalidArgumentException('allowed_tools must be a list of tool names.');
        }

        $normalized = [];
        foreach ($items as $item) {
            if (!is_string($item)) {
                throw new \InvalidArgumentException('Each tool name in allowed_tools must be a string.');
            }
            $tool = trim($item);
            if ($tool === '') {
                continue;
            }
            if (!preg_match(self::TOOL_PATTERN, $tool)) {
                throw new \InvalidArgumentException(sprintf('Invalid MCP tool name "%s".', $tool));
            }
            $normalized[$tool] = $tool;
        }

        if (count($normalized) > self::MAX_ALLOWED_TOOLS) {
            throw new \InvalidArgumentException(
                sprintf('A maximum of %d allowed tools per server is supported.', self::MAX_ALLOWED_TOOLS)
            );
        }

        return array_values($normalized);
    }

    /**
     * @return list<string>
     */
    private function filterStoredTools(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $item) {
            if (is_string($item) && preg_match(self::TOOL_PATTERN, $item)) {
                $out[$item] = $item;
                if (count($out) >= self::MAX_ALLOWED_TOOLS) {
                    break;
                }
            }
        }

        return array_values($out);
    }

    private function clampTimeout(mixed $value): int
    {
        if ($value === null || $value === '') {
            return self::DEFAULT_TIMEOUT;
        }
        $seconds = filter_var($value, FILTER_VALIDATE_INT);
        if ($seconds === false) {
            return self::DEFAULT_TIMEOUT;
        }

        return max(self::MIN_TIMEOUT, min(self::MAX_TIMEOUT, (int) $seconds));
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

    /**
     * @param list<array<string, mixed>> $existingServers
     */
    private function generateUniqueId(string $name, array $existingServers): string
    {
        $slug = strtolower($name);
        $slug = preg_replace('/[^a-z0-9_-]+/', '-', $slug) ?? '';
        $slug = trim($slug, '-_');
        $slug = ltrim($slug, '-_');
        if ($slug === '' || !preg_match('/^[a-z0-9]/', $slug)) {
            $slug = 'mcp-' . bin2hex(random_bytes(4));
        }
        $base = substr($slug, 0, 40);

        $existingIds = [];
        foreach ($existingServers as $server) {
            $existingIds[(string) $server['id']] = true;
        }

        $candidate = $base;
        $suffix = 2;
        while (isset($existingIds[$candidate])) {
            $candidate = substr($base, 0, 44) . '-' . $suffix;
            $suffix++;
        }

        return $candidate;
    }
}
