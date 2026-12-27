<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Discovery;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use ThirdParty\BlogArticle\Model\Config;
use ThirdParty\BlogArticle\Model\Discovery\Documents;
use ThirdParty\BlogArticle\Model\Discovery\PublicArticles;

abstract class AbstractDiscovery implements HttpGetActionInterface
{
    public function __construct(
        protected RequestInterface $request,
        private RawFactory $rawFactory,
        private Config $config,
        protected PublicArticles $articles,
        protected Documents $documents
    ) {
    }

    protected function feedsEnabled(): bool
    {
        return $this->request->getParam('preview') === null && $this->config->isDiscoveryFeedsEnabled();
    }

    protected function toolsEnabled(): bool
    {
        return $this->request->getParam('preview') === null && $this->config->isWebMcpEnabled();
    }

    protected function requestedArticle(): ?array
    {
        $id = $this->request->getParam('id');
        if ((!is_string($id) && !is_int($id)) || !preg_match('/^[1-9][0-9]*$/D', (string) $id)) {
            return null;
        }
        $id = filter_var($id, FILTER_VALIDATE_INT);
        return $id === false ? null : $this->articles->article($id);
    }

    protected function notFound(): Raw
    {
        return $this->response('', 'text/plain', 404);
    }

    protected function json(array $data, string $type = 'application/json'): Raw
    {
        return $this->response(json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
        ), $type);
    }

    protected function response(string $body, string $type, int $status = 200): Raw
    {
        $result = $this->rawFactory->create();
        $result->setHttpResponseCode($status);
        $result->setHeader('Content-Type', $type . '; charset=UTF-8', true);
        $result->setHeader('Cache-Control', 'no-store', true);
        $result->setHeader('X-Content-Type-Options', 'nosniff', true);
        if ($type === 'application/json' || $status === 404) {
            $result->setHeader('X-Robots-Tag', 'noindex', true);
        }
        return $result->setContents($body);
    }
}
