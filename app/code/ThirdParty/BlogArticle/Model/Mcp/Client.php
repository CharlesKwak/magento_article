<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Mcp;

use Magento\Framework\HTTP\Client\CurlFactory;
use ThirdParty\BlogArticle\Model\Editorial\Provider\EndpointGuard;

/**
 * Outbound Streamable HTTP JSON-RPC 2.0 MCP Client with SSRF protection,
 * response size caps, allow-list enforcement, and JSON/SSE response parsing.
 */
class Client
{
    public const MAX_RESPONSE_BYTES = 65536;
    public const CONNECT_TIMEOUT = 5;
    public const MIN_TIMEOUT = 3;
    public const MAX_TIMEOUT = 30;
    public const DEFAULT_TIMEOUT = 12;
    public const CLIENT_NAME = 'forma-editorial-studio-magento';
    public const CLIENT_VERSION = '2.35.0';

    private const TOOL_PATTERN = '/^[a-zA-Z0-9._:-]{1,100}$/D';

    public function __construct(
        private CurlFactory $curlFactory
    ) {
    }

    /**
     * Test connectivity to an external Streamable HTTP MCP server via initialize + tools/list.
     *
     * @param array<string, mixed> $serverConfig
     * @param callable(string): array<int, string>|null $dnsResolver Optional resolver for deterministic tests.
     * @return array{
     *   ok: bool,
     *   server_info: array<string, mixed>,
     *   protocol_version: string,
     *   tools: list<array<string, mixed>>,
     *   error: ?string,
     *   latency_ms: int
     * }
     */
    public function testAndDiscover(array $serverConfig, ?callable $dnsResolver = null): array
    {
        $startedAt = microtime(true);

        try {
            $url = $this->validateUrl($serverConfig['url'] ?? '', $dnsResolver);
            $token = $this->validateToken($serverConfig['bearer_token'] ?? '');
            $timeout = $this->clampTimeout($serverConfig['timeout'] ?? self::DEFAULT_TIMEOUT);

            $initRequest = [
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'initialize',
                'params' => [
                    'protocolVersion' => Protocol::PROTOCOL_VERSION,
                    'capabilities' => new \stdClass(),
                    'clientInfo' => [
                        'name' => self::CLIENT_NAME,
                        'version' => self::CLIENT_VERSION,
                    ],
                ],
            ];

            [$initRpc, $sessionId] = $this->sendRpc($url, $token, $timeout, $initRequest, null);
            if (isset($initRpc['error'])) {
                $message = is_array($initRpc['error'])
                    ? (string) ($initRpc['error']['message'] ?? 'MCP initialize failed.')
                    : 'MCP initialize failed.';
                return $this->discoverFailure($message, $startedAt);
            }

            $initResult = is_array($initRpc['result'] ?? null) ? $initRpc['result'] : [];
            $serverInfo = is_array($initResult['serverInfo'] ?? null) ? $initResult['serverInfo'] : [];
            $protocolVersion = is_string($initResult['protocolVersion'] ?? null)
                ? $initResult['protocolVersion']
                : Protocol::PROTOCOL_VERSION;

            $listRequest = [
                'jsonrpc' => '2.0',
                'id' => 2,
                'method' => 'tools/list',
                'params' => new \stdClass(),
            ];

            [$listRpc] = $this->sendRpc($url, $token, $timeout, $listRequest, $sessionId);
            if (isset($listRpc['error'])) {
                $message = is_array($listRpc['error'])
                    ? (string) ($listRpc['error']['message'] ?? 'MCP tools/list failed.')
                    : 'MCP tools/list failed.';
                return $this->discoverFailure($message, $startedAt);
            }

            $listResult = is_array($listRpc['result'] ?? null) ? $listRpc['result'] : [];
            $rawTools = is_array($listResult['tools'] ?? null) ? $listResult['tools'] : [];
            $tools = $this->sanitizeDiscoveredTools($rawTools);

            return [
                'ok' => true,
                'server_info' => $serverInfo,
                'protocol_version' => $protocolVersion,
                'tools' => $tools,
                'error' => null,
                'latency_ms' => $this->elapsedMs($startedAt),
            ];
        } catch (\Throwable $error) {
            return $this->discoverFailure($error->getMessage(), $startedAt);
        }
    }

    /**
     * Invoke an allow-listed tool on an external Streamable HTTP MCP server.
     *
     * @param array<string, mixed> $serverConfig
     * @param array<string, mixed> $arguments
     * @param callable(string): array<int, string>|null $dnsResolver Optional resolver for deterministic tests.
     * @return array{ok: bool, content: string, is_error: bool, latency_ms: int}
     */
    public function callTool(
        array $serverConfig,
        string $toolName,
        array $arguments = [],
        ?callable $dnsResolver = null
    ): array {
        $startedAt = microtime(true);
        $toolName = trim($toolName);

        if ($toolName === '' || !preg_match(self::TOOL_PATTERN, $toolName)) {
            return $this->toolFailure('Invalid MCP tool name.', $startedAt);
        }

        if (array_key_exists('enabled', $serverConfig) && !$serverConfig['enabled']) {
            return $this->toolFailure('External MCP server is disabled.', $startedAt);
        }

        $allowedTools = [];
        foreach ((array) ($serverConfig['allowed_tools'] ?? []) as $allowed) {
            if (is_string($allowed) && trim($allowed) !== '') {
                $allowedTools[] = trim($allowed);
            }
        }

        if ($allowedTools !== []) {
            if (!in_array($toolName, $allowedTools, true)) {
                return $this->toolFailure(
                    sprintf('Tool "%s" is not permitted by this server allow-list.', $toolName),
                    $startedAt
                );
            }
        } elseif (empty($serverConfig['allow_all_read_tools'])) {
            return $this->toolFailure(
                'No allowed tools are configured for this external MCP server.',
                $startedAt
            );
        }

        try {
            $url = $this->validateUrl($serverConfig['url'] ?? '', $dnsResolver);
            $token = $this->validateToken($serverConfig['bearer_token'] ?? '');
            $timeout = $this->clampTimeout($serverConfig['timeout'] ?? self::DEFAULT_TIMEOUT);

            $request = [
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'tools/call',
                'params' => [
                    'name' => $toolName,
                    'arguments' => $arguments === [] ? new \stdClass() : $arguments,
                ],
            ];

            [$rpc] = $this->sendRpc($url, $token, $timeout, $request, null);
            if (isset($rpc['error'])) {
                $message = is_array($rpc['error'])
                    ? (string) ($rpc['error']['message'] ?? 'External MCP tool call failed.')
                    : 'External MCP tool call failed.';
                return $this->toolFailure($message, $startedAt);
            }

            $result = is_array($rpc['result'] ?? null) ? $rpc['result'] : [];
            $isError = !empty($result['isError']);
            $content = $this->extractToolContent($result);

            return [
                'ok' => !$isError,
                'content' => $content,
                'is_error' => $isError,
                'latency_ms' => $this->elapsedMs($startedAt),
            ];
        } catch (\Throwable $error) {
            return $this->toolFailure($error->getMessage(), $startedAt);
        }
    }

    /**
     * Parse either an application/json or text/event-stream Streamable HTTP MCP response body.
     *
     * @return array<string, mixed>
     */
    public function parseResponseBody(string $body, string $contentType = '', mixed $expectedId = null): array
    {
        if (strlen($body) > self::MAX_RESPONSE_BYTES) {
            throw new \RuntimeException('External MCP response exceeded the 64KB size limit.');
        }

        $trimmed = trim($body);
        if ($trimmed === '') {
            throw new \RuntimeException('External MCP server returned an empty response.');
        }

        $normalizedType = strtolower(trim($contentType));
        $isSse = str_contains($normalizedType, 'text/event-stream')
            || (!str_starts_with($trimmed, '{') && !str_starts_with($trimmed, '[') && preg_match('/^data:/m', $trimmed));

        if ($isSse) {
            return $this->parseSsePayload($trimmed, $expectedId);
        }

        try {
            $decoded = json_decode($trimmed, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \RuntimeException('External MCP server returned invalid JSON.');
        }

        if (!is_array($decoded)) {
            throw new \RuntimeException('External MCP server response must be a JSON object.');
        }

        // Handle JSON-RPC batch array by selecting matching response object.
        if (array_is_list($decoded)) {
            return $this->selectRpcMessage($decoded, $expectedId);
        }

        return $decoded;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{0: array<string, mixed>, 1: ?string}
     */
    private function sendRpc(
        string $url,
        string $token,
        int $timeout,
        array $payload,
        ?string $sessionId
    ): array {
        $client = $this->curlFactory->create();
        $client->setTimeout($timeout);
        $client->setOption(CURLOPT_CONNECTTIMEOUT, self::CONNECT_TIMEOUT);
        $client->setOption(CURLOPT_FOLLOWLOCATION, false);
        if (defined('CURLOPT_MAXREDIRS')) {
            $client->setOption(CURLOPT_MAXREDIRS, 0);
        }
        if (defined('CURLOPT_MAXFILESIZE')) {
            $client->setOption(CURLOPT_MAXFILESIZE, self::MAX_RESPONSE_BYTES);
        }

        $client->addHeader('Content-Type', 'application/json');
        $client->addHeader('Accept', 'application/json, text/event-stream');
        $client->addHeader('MCP-Protocol-Version', Protocol::PROTOCOL_VERSION);
        if ($token !== '') {
            $client->addHeader('Authorization', 'Bearer ' . $token);
        }
        if ($sessionId !== null && $sessionId !== '' && !preg_match('/[\r\n\x00-\x1f\x7f]/', $sessionId)) {
            $client->addHeader('Mcp-Session-Id', $sessionId);
        }

        $encoded = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );

        $client->post($url, $encoded);

        $status = (int) $client->getStatus();
        $body = (string) $client->getBody();
        if (strlen($body) > self::MAX_RESPONSE_BYTES) {
            throw new \RuntimeException('External MCP response exceeded the 64KB size limit.');
        }

        if ($status < 200 || $status >= 300) {
            throw new \RuntimeException(sprintf('External MCP server returned HTTP %d.', $status));
        }

        $headers = $this->extractResponseHeaders($client);
        $contentType = $headers['content-type'] ?? '';
        $returnedSessionId = $headers['mcp-session-id'] ?? $sessionId;
        if ($returnedSessionId !== null && preg_match('/[\r\n\x00-\x1f\x7f]/', $returnedSessionId)) {
            $returnedSessionId = null;
        }

        $rpc = $this->parseResponseBody($body, $contentType, $payload['id'] ?? null);

        return [$rpc, $returnedSessionId];
    }

    /**
     * @return array<string, mixed>
     */
    private function parseSsePayload(string $raw, mixed $expectedId): array
    {
        $lines = preg_split("/\r\n|\n|\r/", $raw) ?: [];
        $messages = [];
        $dataLines = [];

        $flush = static function () use (&$dataLines, &$messages): void {
            if ($dataLines === []) {
                return;
            }
            $eventData = trim(implode("\n", $dataLines));
            $dataLines = [];
            if ($eventData === '' || $eventData === '[DONE]') {
                return;
            }
            try {
                $decoded = json_decode($eventData, true, 64, JSON_THROW_ON_ERROR);
                if (is_array($decoded)) {
                    $messages[] = $decoded;
                }
            } catch (\JsonException) {
                // Skip non-JSON SSE event data frames.
            }
        };

        foreach ($lines as $line) {
            if ($line === '') {
                $flush();
                continue;
            }
            if (str_starts_with($line, ':')) {
                continue;
            }
            if (str_starts_with($line, 'data:')) {
                $value = substr($line, 5);
                if (str_starts_with($value, ' ')) {
                    $value = substr($value, 1);
                }
                $dataLines[] = $value;
            }
        }
        $flush();

        if ($messages === []) {
            throw new \RuntimeException('External MCP SSE stream contained no valid JSON-RPC message.');
        }

        return $this->selectRpcMessage($messages, $expectedId);
    }

    /**
     * @param list<mixed> $messages
     * @return array<string, mixed>
     */
    private function selectRpcMessage(array $messages, mixed $expectedId): array
    {
        $fallback = null;
        foreach ($messages as $message) {
            if (!is_array($message)) {
                continue;
            }
            if ($expectedId !== null && array_key_exists('id', $message) && $message['id'] === $expectedId) {
                return $message;
            }
            if (array_key_exists('result', $message) || array_key_exists('error', $message)) {
                $fallback = $message;
            }
        }

        if ($fallback !== null) {
            return $fallback;
        }

        throw new \RuntimeException('External MCP response did not include a JSON-RPC result or error.');
    }

    /**
     * @param array<string, mixed> $result
     */
    private function extractToolContent(array $result): string
    {
        $parts = [];
        $content = $result['content'] ?? null;
        if (is_array($content)) {
            foreach ($content as $item) {
                if (!is_array($item)) {
                    continue;
                }
                if (($item['type'] ?? '') === 'text' && is_string($item['text'] ?? null)) {
                    $parts[] = $item['text'];
                } else {
                    $encoded = json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    if (is_string($encoded)) {
                        $parts[] = $encoded;
                    }
                }
            }
        } elseif (is_string($content)) {
            $parts[] = $content;
        }

        $joined = implode("\n", $parts);
        if (strlen($joined) > self::MAX_RESPONSE_BYTES) {
            $joined = substr($joined, 0, self::MAX_RESPONSE_BYTES);
        }

        return $joined;
    }

    /**
     * @param array<mixed> $rawTools
     * @return list<array<string, mixed>>
     */
    private function sanitizeDiscoveredTools(array $rawTools): array
    {
        $tools = [];
        foreach ($rawTools as $tool) {
            if (!is_array($tool)) {
                continue;
            }
            $name = is_string($tool['name'] ?? null) ? trim($tool['name']) : '';
            if ($name === '' || !preg_match(self::TOOL_PATTERN, $name)) {
                continue;
            }
            $description = is_string($tool['description'] ?? null) ? trim($tool['description']) : '';
            $tools[] = [
                'name' => $name,
                'description' => substr($description, 0, 500),
                'inputSchema' => is_array($tool['inputSchema'] ?? null) ? $tool['inputSchema'] : [],
                'annotations' => is_array($tool['annotations'] ?? null) ? $tool['annotations'] : [],
            ];
            if (count($tools) >= 100) {
                break;
            }
        }

        return $tools;
    }

    /**
     * @return array<string, string>
     */
    private function extractResponseHeaders(object $client): array
    {
        $normalized = [];
        if (method_exists($client, 'getHeaders')) {
            $rawHeaders = $client->getHeaders();
            if (is_array($rawHeaders)) {
                foreach ($rawHeaders as $key => $value) {
                    if (is_string($key)) {
                        $normalized[strtolower(trim($key))] = is_array($value)
                            ? trim((string) end($value))
                            : trim((string) $value);
                    }
                }
            }
        }

        return $normalized;
    }

    /**
     * @param callable(string): array<int, string>|null $dnsResolver
     */
    private function validateUrl(mixed $url, ?callable $dnsResolver = null): string
    {
        if (!is_string($url) || trim($url) === '') {
            throw new \InvalidArgumentException('External MCP server URL is required.');
        }

        $url = trim($url);
        $validated = EndpointGuard::validateUrl($url, false, $dnsResolver);
        if (!str_starts_with(strtolower($validated), 'https://')) {
            throw new \InvalidArgumentException('External MCP server URL must use HTTPS.');
        }

        return $validated;
    }

    private function validateToken(mixed $token): string
    {
        if ($token === null || $token === '') {
            return '';
        }
        if (!is_string($token)) {
            throw new \InvalidArgumentException('External MCP bearer token must be a string.');
        }
        if (preg_match('/[\r\n\x00-\x1f\x7f]/', $token)) {
            throw new \InvalidArgumentException('External MCP bearer token contains invalid control characters.');
        }

        return trim($token);
    }

    private function clampTimeout(mixed $timeout): int
    {
        if ($timeout === null || $timeout === '') {
            return self::DEFAULT_TIMEOUT;
        }
        $seconds = filter_var($timeout, FILTER_VALIDATE_INT);
        if ($seconds === false) {
            return self::DEFAULT_TIMEOUT;
        }

        return max(self::MIN_TIMEOUT, min(self::MAX_TIMEOUT, (int) $seconds));
    }

    private function elapsedMs(float $startedAt): int
    {
        return max(0, (int) round((microtime(true) - $startedAt) * 1000));
    }

    /**
     * @return array{
     *   ok: false,
     *   server_info: array<string, mixed>,
     *   protocol_version: string,
     *   tools: list<array<string, mixed>>,
     *   error: string,
     *   latency_ms: int
     * }
     */
    private function discoverFailure(string $message, float $startedAt): array
    {
        return [
            'ok' => false,
            'server_info' => [],
            'protocol_version' => '',
            'tools' => [],
            'error' => $message !== '' ? $message : 'External MCP connection failed.',
            'latency_ms' => $this->elapsedMs($startedAt),
        ];
    }

    /**
     * @return array{ok: false, content: string, is_error: true, latency_ms: int}
     */
    private function toolFailure(string $message, float $startedAt): array
    {
        return [
            'ok' => false,
            'content' => $message !== '' ? $message : 'External MCP tool call failed.',
            'is_error' => true,
            'latency_ms' => $this->elapsedMs($startedAt),
        ];
    }
}
