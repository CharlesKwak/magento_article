<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Mcp;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\Mcp\Protocol;
use ThirdParty\BlogArticle\Model\Mcp\Server;
use ThirdParty\BlogArticle\Model\Mcp\Settings;

/**
 * Inbound Streamable HTTP MCP endpoint at /blog/mcp/endpoint.
 *
 * Protected by opt-in enablement (404 when disabled), constant-time Bearer token
 * authentication (401 on mismatch), strict 256KB body cap (413), and no-store headers.
 */
class Endpoint implements HttpPostActionInterface, CsrfAwareActionInterface
{
    public const MAX_BODY_BYTES = 262144;

    public function __construct(
        private RequestInterface $request,
        private RawFactory $rawFactory,
        private Settings $settings,
        private Server $server,
        private ?StoreManagerInterface $storeManager = null
    ) {
    }

    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }

    public function execute(): Raw
    {
        [$websiteId, $storeId] = $this->resolveScope();

        if (!$this->settings->isServerEnabled($websiteId)) {
            return $this->jsonResponse(['error' => 'Not found.'], 404);
        }

        $authorization = $this->extractAuthorizationHeader();
        if (!$this->settings->verifyBearerToken($authorization, $websiteId)) {
            $result = $this->jsonResponse(['error' => 'Unauthorized.'], 401);
            $result->setHeader('WWW-Authenticate', 'Bearer', true);
            return $result;
        }

        $contentLength = $this->extractHeader('Content-Length');
        if ($contentLength !== '' && ctype_digit($contentLength) && (int) $contentLength > self::MAX_BODY_BYTES) {
            return $this->jsonResponse(['error' => 'Payload too large.'], 413);
        }

        $body = $this->extractRawBody();
        if (strlen($body) > self::MAX_BODY_BYTES) {
            return $this->jsonResponse(['error' => 'Payload too large.'], 413);
        }

        $responseJson = $this->server->handleJson($body, [
            'transport' => 'http',
            'website_id' => $websiteId,
            'store_id' => $storeId,
        ]);

        if ($responseJson === null) {
            return $this->rawResponse('', 202);
        }

        $result = $this->rawResponse($responseJson, 200);
        $result->setHeader('MCP-Protocol-Version', Protocol::PROTOCOL_VERSION, true);

        return $result;
    }

    /**
     * @return array{0: ?int, 1: ?int}
     */
    private function resolveScope(): array
    {
        if ($this->storeManager === null || !method_exists($this->storeManager, 'getStore')) {
            return [null, null];
        }

        try {
            $store = $this->storeManager->getStore();
            if (!is_object($store)) {
                return [null, null];
            }
            $websiteId = method_exists($store, 'getWebsiteId') ? (int) $store->getWebsiteId() : 0;
            $storeId = method_exists($store, 'getId') ? (int) $store->getId() : 0;

            return [
                $websiteId > 0 ? $websiteId : null,
                $storeId > 0 ? $storeId : null,
            ];
        } catch (\Throwable) {
            return [null, null];
        }
    }

    private function extractAuthorizationHeader(): string
    {
        $header = $this->extractHeader('Authorization');
        if ($header !== '') {
            return $header;
        }

        if (method_exists($this->request, 'getServer')) {
            foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $serverKey) {
                $value = $this->request->getServer($serverKey);
                if (is_string($value) && trim($value) !== '') {
                    return trim($value);
                }
            }
        }

        return '';
    }

    private function extractHeader(string $name): string
    {
        if (method_exists($this->request, 'getHeader')) {
            $value = $this->request->getHeader($name);
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return '';
    }

    private function extractRawBody(): string
    {
        if (method_exists($this->request, 'getContent')) {
            $content = $this->request->getContent();
            return is_string($content) ? $content : '';
        }

        return '';
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function jsonResponse(array $payload, int $status): Raw
    {
        $body = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
        );

        return $this->rawResponse($body, $status);
    }

    private function rawResponse(string $body, int $status): Raw
    {
        $result = $this->rawFactory->create();
        $result->setHttpResponseCode($status);
        $result->setHeader('Cache-Control', 'no-store', true);
        $result->setHeader('Content-Type', 'application/json; charset=UTF-8', true);
        $result->setHeader('X-Content-Type-Options', 'nosniff', true);
        $result->setHeader('X-Robots-Tag', 'noindex', true);

        return $result->setContents($body);
    }
}
