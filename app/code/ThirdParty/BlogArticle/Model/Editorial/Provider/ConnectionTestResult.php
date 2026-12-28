<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial\Provider;

final class ConnectionTestResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly string $provider,
        public readonly string $model,
        public readonly int $latencyMs,
        public readonly string $message,
        public readonly int $httpStatus = 0
    ) {
    }

    /**
     * @return array{ok: bool, provider: string, model: string, latency_ms: int, message: string, http_status: int}
     */
    public function toArray(): array
    {
        return [
            'ok' => $this->ok,
            'provider' => $this->provider,
            'model' => $this->model,
            'latency_ms' => $this->latencyMs,
            'message' => $this->message,
            'http_status' => $this->httpStatus,
        ];
    }
}
