<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Adminhtml\Studio;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\LocalizedException;
use ThirdParty\BlogArticle\Model\Editorial\Provider\EndpointGuard;
use ThirdParty\BlogArticle\Model\Editorial\Provider\ProviderCredentials;
use ThirdParty\BlogArticle\Model\Editorial\Provider\ProviderRegistry;
use ThirdParty\BlogArticle\Model\Editorial\Settings;

/**
 * Admin AJAX endpoint to test or save BYOK LLM provider settings (Default or Website scope).
 */
class Configure extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'ThirdParty_BlogArticle::config';

    public function __construct(
        Action\Context $context,
        private JsonFactory $jsonFactory,
        private Settings $settings,
        private ProviderRegistry $providerRegistry,
        private WriterInterface $configWriter,
        private TypeListInterface $cacheTypeList,
        private EncryptorInterface $encryptor
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $result = $this->jsonFactory->create()->setHeader('Cache-Control', 'no-store', true);

        try {
            $post = (array) $this->getRequest()->getPostValue();
            $mode = strtolower(trim((string) ($post['mode'] ?? 'test')));
            if (!in_array($mode, ['test', 'save'], true)) {
                throw new \InvalidArgumentException('Mode must be "test" or "save".');
            }

            $websiteId = $this->parseWebsiteId($post['website_id'] ?? null);

            $provider = array_key_exists('provider', $post) && trim((string) $post['provider']) !== ''
                ? Settings::validateProvider((string) $post['provider'])
                : $this->settings->provider($websiteId);
            if (!$this->providerRegistry->has($provider)) {
                throw new \InvalidArgumentException('Unsupported AI provider.');
            }

            $model = array_key_exists('model', $post)
                ? trim((string) $post['model'])
                : $this->settings->model($websiteId);
            if ($model !== '' && !Settings::isValidModel($model)) {
                throw new \InvalidArgumentException('Invalid AI model identifier.');
            }

            $customEndpoint = array_key_exists('custom_endpoint', $post)
                ? trim((string) $post['custom_endpoint'])
                : $this->settings->customEndpoint($websiteId);
            if ($provider === 'openai_compatible') {
                if ($customEndpoint !== '') {
                    $customEndpoint = EndpointGuard::validateUrl($customEndpoint);
                }
            } else {
                $customEndpoint = '';
            }

            $dailyLimit = array_key_exists('daily_request_limit', $post) && trim((string) $post['daily_request_limit']) !== ''
                ? $this->parseIntLimit($post['daily_request_limit'], 'Daily request limit', Settings::MIN_DAILY_LIMIT, Settings::MAX_DAILY_LIMIT)
                : $this->settings->dailyRequestLimit($websiteId);

            $maxOutputTokens = array_key_exists('max_output_tokens', $post) && trim((string) $post['max_output_tokens']) !== ''
                ? $this->parseIntLimit($post['max_output_tokens'], 'Max output tokens', Settings::MIN_MAX_OUTPUT_TOKENS, Settings::MAX_MAX_OUTPUT_TOKENS)
                : $this->settings->maxOutputTokens($websiteId);

            $clearKey = !empty($post['clear_api_key']) && (string) $post['clear_api_key'] !== '0';
            $submittedKey = array_key_exists('api_key', $post) ? trim((string) $post['api_key']) : '';
            if ($submittedKey !== '' && preg_match('/[\r\n]/', $submittedKey)) {
                throw new \InvalidArgumentException('API key must not contain newline characters.');
            }
            $effectiveKey = $clearKey
                ? ''
                : ($submittedKey !== '' ? $submittedKey : $this->settings->key($websiteId));

            $creds = new ProviderCredentials(
                $provider,
                $model,
                $effectiveKey,
                $customEndpoint,
                $maxOutputTokens,
                $dailyLimit
            );

            if ($mode === 'test') {
                if ($provider === 'openai_compatible' && $customEndpoint === '') {
                    throw new \InvalidArgumentException('Custom HTTPS endpoint is required for OpenAI-compatible providers.');
                }
                if ($model === '' || $effectiveKey === '') {
                    throw new \InvalidArgumentException('Model and API key are required to test the connection.');
                }
                $testResult = $this->providerRegistry->get($provider)->testConnection($creds);
                if (!$testResult->ok) {
                    $result->setHttpResponseCode(422);
                }
                return $result->setData([
                    'ok' => $testResult->ok,
                    'test' => $testResult->toArray(),
                    'status' => $this->settings->statusSummary($websiteId),
                ]);
            }

            $enabledFlag = array_key_exists('enabled', $post)
                ? !in_array(strtolower(trim((string) $post['enabled'])), ['', '0', 'false', 'no'], true)
                : $this->settings->enabled($websiteId);

            if ($enabledFlag) {
                if ($model === '') {
                    throw new \InvalidArgumentException('A valid model ID is required when enabling AI suggestions.');
                }
                if ($effectiveKey === '') {
                    throw new \InvalidArgumentException('An API key is required when enabling AI suggestions.');
                }
                if ($provider === 'openai_compatible' && $customEndpoint === '') {
                    throw new \InvalidArgumentException('A valid HTTPS endpoint URL is required for OpenAI-compatible providers.');
                }
            }

            $testPayload = null;
            if (!empty($post['test_before_save']) && (string) $post['test_before_save'] !== '0') {
                $testResult = $this->providerRegistry->get($provider)->testConnection($creds);
                $testPayload = $testResult->toArray();
                if (!$testResult->ok) {
                    $result->setHttpResponseCode(422);
                    return $result->setData([
                        'ok' => false,
                        'error' => $testResult->message,
                        'test' => $testPayload,
                    ]);
                }
            }

            $scope = ($websiteId !== null && $websiteId > 0)
                ? Settings::websitesScope()
                : Settings::defaultScope();
            $scopeId = ($websiteId !== null && $websiteId > 0) ? $websiteId : 0;

            $this->configWriter->save(Settings::PREFIX . 'enabled', $enabledFlag ? '1' : '0', $scope, $scopeId);
            $this->configWriter->save(Settings::PREFIX . 'provider', $provider, $scope, $scopeId);
            $this->configWriter->save(Settings::PREFIX . 'model', $model, $scope, $scopeId);
            $this->configWriter->save(Settings::PREFIX . 'custom_endpoint', $customEndpoint, $scope, $scopeId);
            $this->configWriter->save(Settings::PREFIX . 'daily_request_limit', (string) $dailyLimit, $scope, $scopeId);
            $this->configWriter->save(Settings::PREFIX . 'max_output_tokens', (string) $maxOutputTokens, $scope, $scopeId);

            if (array_key_exists('studio_enabled', $post)) {
                $studioOn = !in_array(strtolower(trim((string) $post['studio_enabled'])), ['0', 'false', 'no'], true);
                $this->configWriter->save(Settings::PREFIX . 'studio_enabled', $studioOn ? '1' : '0', $scope, $scopeId);
            }
            if ($clearKey) {
                $this->configWriter->save(Settings::PREFIX . 'api_key', '', $scope, $scopeId);
            } elseif ($submittedKey !== '') {
                $this->configWriter->save(
                    Settings::PREFIX . 'api_key',
                    (string) $this->encryptor->encrypt($submittedKey),
                    $scope,
                    $scopeId
                );
            }

            $this->cacheTypeList->cleanType('config');

            $configured = $creds->isConfigured();
            $status = [
                'enabled' => $enabledFlag && $configured,
                'configured' => $configured,
                'provider' => $provider,
                'model' => $model,
                'custom_endpoint' => $customEndpoint,
                'key_hint' => Settings::maskKey($effectiveKey),
                'daily_request_limit' => $dailyLimit,
                'max_output_tokens' => $maxOutputTokens,
            ];

            $response = [
                'ok' => true,
                'status' => $status,
            ];
            if ($testPayload !== null) {
                $response['test'] = $testPayload;
            }
            return $result->setData($response);
        } catch (\InvalidArgumentException|LocalizedException $error) {
            $result->setHttpResponseCode(422);
            return $result->setData([
                'ok' => false,
                'error' => $error->getMessage(),
            ]);
        } catch (\Throwable) {
            $result->setHttpResponseCode(502);
            return $result->setData([
                'ok' => false,
                'error' => 'Could not process AI provider configuration.',
            ]);
        }
    }

    private function parseWebsiteId(mixed $raw): ?int
    {
        if ($raw === null || $raw === '' || $raw === 0 || $raw === '0') {
            return null;
        }
        $id = filter_var($raw, FILTER_VALIDATE_INT);
        if ($id === false || $id < 0) {
            throw new \InvalidArgumentException('Invalid website ID.');
        }
        return $id > 0 ? $id : null;
    }

    private function parseIntLimit(mixed $raw, string $label, int $min, int $max): int
    {
        if (!is_numeric($raw)) {
            throw new \InvalidArgumentException($label . ' must be a number.');
        }
        return max($min, min($max, (int) $raw));
    }
}
