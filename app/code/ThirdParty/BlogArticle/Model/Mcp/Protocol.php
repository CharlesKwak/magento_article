<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Mcp;

/**
 * JSON-RPC 2.0 and Model Context Protocol (MCP) framing helpers.
 */
final class Protocol
{
    public const PROTOCOL_VERSION = '2025-03-26';
    public const SUPPORTED_VERSIONS = ['2025-03-26', '2024-11-05'];

    public const PARSE_ERROR = -32700;
    public const INVALID_REQUEST = -32600;
    public const METHOD_NOT_FOUND = -32601;
    public const INVALID_PARAMS = -32602;
    public const INTERNAL_ERROR = -32603;

    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_INVALID_UTF8_SUBSTITUTE
        | JSON_THROW_ON_ERROR;

    /**
     * Decode and validate an incoming JSON-RPC 2.0 request or notification payload.
     *
     * @return array<string, mixed>
     * @throws \InvalidArgumentException with code PARSE_ERROR or INVALID_REQUEST
     */
    public static function decodeRequest(string $raw): array
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            throw new \InvalidArgumentException('Empty JSON-RPC payload.', self::PARSE_ERROR);
        }

        try {
            $decoded = json_decode($trimmed, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \InvalidArgumentException('Malformed JSON payload.', self::PARSE_ERROR);
        }

        if (!is_array($decoded) || $decoded === [] || array_is_list($decoded)) {
            throw new \InvalidArgumentException('JSON-RPC request must be a JSON object.', self::INVALID_REQUEST);
        }

        if (($decoded['jsonrpc'] ?? null) !== '2.0') {
            throw new \InvalidArgumentException('Unsupported JSON-RPC version; expected "2.0".', self::INVALID_REQUEST);
        }

        if (!isset($decoded['method']) || !is_string($decoded['method']) || trim($decoded['method']) === '') {
            throw new \InvalidArgumentException('JSON-RPC request must include a non-empty string method.', self::INVALID_REQUEST);
        }

        if (array_key_exists('id', $decoded) && !self::isValidId($decoded['id'])) {
            throw new \InvalidArgumentException('JSON-RPC id must be a string, integer, or null.', self::INVALID_REQUEST);
        }

        if (array_key_exists('params', $decoded) && $decoded['params'] !== null && !is_array($decoded['params'])) {
            throw new \InvalidArgumentException('JSON-RPC params must be an object or array.', self::INVALID_REQUEST);
        }

        return $decoded;
    }

    /**
     * Build a JSON-RPC 2.0 success response envelope.
     *
     * @param mixed $id
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    public static function success(mixed $id, array $result): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => self::isValidId($id) ? $id : null,
            'result' => $result,
        ];
    }

    /**
     * Build a JSON-RPC 2.0 error response envelope.
     *
     * @param mixed $id
     * @param array<string, mixed>|null $data
     * @return array<string, mixed>
     */
    public static function error(mixed $id, int $code, string $message, ?array $data = null): array
    {
        $error = [
            'code' => $code,
            'message' => $message,
        ];
        if ($data !== null) {
            $error['data'] = $data;
        }

        return [
            'jsonrpc' => '2.0',
            'id' => self::isValidId($id) ? $id : null,
            'error' => $error,
        ];
    }

    /**
     * Format an MCP tools/call result object.
     *
     * @param array<mixed>|string $payload
     * @return array{content: list<array{type: string, text: string}>, isError: bool}
     */
    public static function toolResult(array|string $payload, bool $isError = false): array
    {
        $text = is_string($payload)
            ? $payload
            : json_encode($payload, self::JSON_FLAGS);

        return [
            'content' => [
                [
                    'type' => 'text',
                    'text' => $text,
                ],
            ],
            'isError' => $isError,
        ];
    }

    /**
     * Encode a JSON-RPC message to wire JSON, ensuring empty top-level result objects encode as {}.
     *
     * @param array<string, mixed> $message
     */
    public static function encode(array $message): string
    {
        if (array_key_exists('result', $message) && $message['result'] === []) {
            $message['result'] = new \stdClass();
        }

        return json_encode($message, self::JSON_FLAGS);
    }

    public static function isNotification(array $request): bool
    {
        return !array_key_exists('id', $request);
    }

    public static function isValidId(mixed $id): bool
    {
        return $id === null || is_int($id) || is_string($id);
    }

    public static function negotiateVersion(?string $clientVersion): string
    {
        if ($clientVersion !== null && in_array($clientVersion, self::SUPPORTED_VERSIONS, true)) {
            return $clientVersion;
        }

        return self::PROTOCOL_VERSION;
    }
}
