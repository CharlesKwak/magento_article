<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial\Provider;

/**
 * Strict SSRF guard for custom HTTPS LLM endpoints.
 */
class EndpointGuard
{
    private const BLOCKED_HOSTS = [
        'localhost',
        'localhost.localdomain',
        'metadata',
        'metadata.google.internal',
        'metadata.goog',
        'instance-data',
    ];

    private const BLOCKED_SUFFIXES = [
        '.localhost',
        '.local',
        '.internal',
        '.localdomain',
        '.home.arpa',
    ];

    /**
     * Validate URL syntax, scheme, host rules, IP literals, and DNS resolution (fail-closed).
     *
     * @param callable(string): array<int, string>|null $dnsResolver Optional resolver for deterministic tests.
     */
    public static function validateUrl(
        string $url,
        bool $allowLocalhost = false,
        ?callable $dnsResolver = null
    ): string {
        $validated = self::validateUrlSyntax($url, $allowLocalhost);
        if ($allowLocalhost) {
            return $validated;
        }

        $host = self::extractHost($validated);
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            if (!self::isSafeIp($host)) {
                throw new \InvalidArgumentException('Endpoint IP address is not allowed.');
            }
            return $validated;
        }

        $ips = $dnsResolver !== null
            ? (array) $dnsResolver($host)
            : self::resolveHostIps($host);

        if ($ips === []) {
            throw new \InvalidArgumentException('Endpoint host could not be resolved.');
        }

        foreach ($ips as $ip) {
            if (!is_string($ip) || !self::isSafeIp($ip)) {
                throw new \InvalidArgumentException('Endpoint resolves to a restricted network address.');
            }
        }

        return $validated;
    }

    /**
     * Validate URL syntax, scheme, userinfo, control chars, blocked hostnames, and IP literals without DNS I/O.
     */
    public static function validateUrlSyntax(string $url, bool $allowLocalhost = false): string
    {
        if ($url === '' || strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            throw new \InvalidArgumentException('Endpoint URL must be a valid HTTPS URL without whitespace or control characters.');
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            throw new \InvalidArgumentException('Endpoint URL could not be parsed.');
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'https') {
            throw new \InvalidArgumentException('Endpoint URL must use the https:// scheme.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new \InvalidArgumentException('Endpoint URL must not contain credentials.');
        }

        if (isset($parts['port']) && ((int) $parts['port'] < 1 || (int) $parts['port'] > 65535)) {
            throw new \InvalidArgumentException('Endpoint URL port is invalid.');
        }

        $rawHost = (string) ($parts['host'] ?? '');
        if ($rawHost === '') {
            throw new \InvalidArgumentException('Endpoint URL must include a host.');
        }

        $host = self::normalizeHost($rawHost);
        if ($host === '') {
            throw new \InvalidArgumentException('Endpoint URL host is invalid.');
        }

        if (!$allowLocalhost) {
            if (in_array($host, self::BLOCKED_HOSTS, true)) {
                throw new \InvalidArgumentException('Endpoint host is restricted.');
            }
            foreach (self::BLOCKED_SUFFIXES as $suffix) {
                if (str_ends_with($host, $suffix)) {
                    throw new \InvalidArgumentException('Endpoint host suffix is restricted.');
                }
            }
            if (self::isObfuscatedIpLiteral($host)) {
                throw new \InvalidArgumentException('Endpoint host uses an unsupported numeric address format.');
            }
            if (filter_var($host, FILTER_VALIDATE_IP) !== false && !self::isSafeIp($host)) {
                throw new \InvalidArgumentException('Endpoint IP address is not allowed.');
            }
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new \InvalidArgumentException('Endpoint URL format is invalid.');
        }

        return $url;
    }

    /**
     * Reject private, reserved, loopback, link-local, CGNAT, metadata, ULA, and IPv4-mapped IPv6 addresses.
     */
    public static function isSafeIp(string $ip): bool
    {
        $ip = trim($ip);
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        $packed = inet_pton($ip);
        if ($packed === false) {
            return false;
        }

        $len = strlen($packed);
        if ($len === 4) {
            $b = array_values(unpack('C4', $packed));
            // 0.0.0.0/8, 10.0.0.0/8, 127.0.0.0/8
            if ($b[0] === 0 || $b[0] === 10 || $b[0] === 127) {
                return false;
            }
            // 100.64.0.0/10 (CGNAT)
            if ($b[0] === 100 && ($b[1] & 0xC0) === 64) {
                return false;
            }
            // 169.254.0.0/16 (Link-local & cloud metadata)
            if ($b[0] === 169 && $b[1] === 254) {
                return false;
            }
            // 172.16.0.0/12 (RFC1918)
            if ($b[0] === 172 && ($b[1] & 0xF0) === 16) {
                return false;
            }
            // 192.0.0.0/24, 192.0.2.0/24, 192.168.0.0/16
            if ($b[0] === 192 && (($b[1] === 0 && ($b[2] === 0 || $b[2] === 2)) || $b[1] === 168)) {
                return false;
            }
            // 198.18.0.0/15 (Benchmark), 198.51.100.0/24 (TEST-NET-2)
            if ($b[0] === 198 && (($b[1] & 0xFE) === 18 || ($b[1] === 51 && $b[2] === 100))) {
                return false;
            }
            // 203.0.113.0/24 (TEST-NET-3)
            if ($b[0] === 203 && $b[1] === 0 && $b[2] === 113) {
                return false;
            }
            // 224.0.0.0/4 multicast and 240.0.0.0/4 reserved
            if ($b[0] >= 224) {
                return false;
            }
            return true;
        }

        if ($len === 16) {
            $b = array_values(unpack('C16', $packed));
            // ::/128 unspecified and ::1/128 loopback and ::/96 IPv4-compatible
            $first12Zero = true;
            for ($i = 0; $i < 12; ++$i) {
                if ($b[$i] !== 0) {
                    $first12Zero = false;
                    break;
                }
            }
            if ($first12Zero) {
                return false;
            }
            // ::ffff:0:0/96 IPv4-mapped IPv6
            $first10Zero = true;
            for ($i = 0; $i < 10; ++$i) {
                if ($b[$i] !== 0) {
                    $first10Zero = false;
                    break;
                }
            }
            if ($first10Zero && $b[10] === 0xFF && $b[11] === 0xFF) {
                return false;
            }
            // fc00::/7 Unique Local Address (ULA)
            if (($b[0] & 0xFE) === 0xFC) {
                return false;
            }
            // fe80::/10 Link-local (and fec0::/10 deprecated site-local)
            if ($b[0] === 0xFE && ($b[1] & 0xC0) === 0x80) {
                return false;
            }
            if ($b[0] === 0xFE && ($b[1] & 0xC0) === 0xC0) {
                return false;
            }
            // ff00::/8 Multicast
            if ($b[0] === 0xFF) {
                return false;
            }
            // 64:ff9b::/96 NAT64 well-known prefix
            if ($b[0] === 0x00 && $b[1] === 0x64 && $b[2] === 0xFF && $b[3] === 0x9B) {
                return false;
            }
            // 100::/64 discard prefix
            if ($b[0] === 0x01 && $b[1] === 0x00 && $b[2] === 0x00 && $b[3] === 0x00
                && $b[4] === 0x00 && $b[5] === 0x00 && $b[6] === 0x00 && $b[7] === 0x00
            ) {
                return false;
            }
            // 2001:db8::/32 documentation
            if ($b[0] === 0x20 && $b[1] === 0x01 && $b[2] === 0x0D && $b[3] === 0xB8) {
                return false;
            }
            return true;
        }

        return false;
    }

    private static function extractHost(string $url): string
    {
        $rawHost = (string) parse_url($url, PHP_URL_HOST);
        return self::normalizeHost($rawHost);
    }

    private static function normalizeHost(string $rawHost): string
    {
        $host = strtolower(trim($rawHost));
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $host = substr($host, 1, -1);
        }
        return rtrim($host, '.');
    }

    private static function isObfuscatedIpLiteral(string $host): bool
    {
        if (ctype_digit($host)) {
            return true;
        }
        if (preg_match('/^0x[0-9a-f]+$/i', $host)) {
            return true;
        }
        if (str_contains($host, '.')) {
            $labels = explode('.', $host);
            $allNumeric = true;
            foreach ($labels as $label) {
                if (!preg_match('/^(?:0x[0-9a-f]+|\d+)$/i', $label)) {
                    $allNumeric = false;
                    break;
                }
            }
            if ($allNumeric && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return list<string>
     */
    private static function resolveHostIps(string $host): array
    {
        $ips = [];
        try {
            $records = dns_get_record($host, DNS_A | DNS_AAAA);
        } catch (\Exception $error) {
            throw new \InvalidArgumentException('Endpoint host could not be resolved.', 0, $error);
        }
        if (is_array($records)) {
            foreach ($records as $record) {
                if (isset($record['ip']) && is_string($record['ip'])) {
                    $ips[] = $record['ip'];
                }
                if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }
        if ($ips === []) {
            $fallback = gethostbynamel($host);
            if (is_array($fallback)) {
                foreach ($fallback as $ip) {
                    if (is_string($ip)) {
                        $ips[] = $ip;
                    }
                }
            }
        }
        return array_values(array_unique($ips));
    }
}
