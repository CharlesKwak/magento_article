<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Console\Command;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use ThirdParty\BlogArticle\Model\Editorial\Provider\EndpointGuard;
use ThirdParty\BlogArticle\Model\Editorial\Provider\ProviderCredentials;
use ThirdParty\BlogArticle\Model\Editorial\Provider\ProviderRegistry;
use ThirdParty\BlogArticle\Model\Editorial\Settings;

/**
 * bin/magento blogarticle:ai:configure
 *
 * Configure BYOK AI provider settings (Default or Website scope). Reads API keys only from STDIN
 * so secrets never appear in command history or process listings.
 */
class AiConfigureCommand extends Command
{
    /** @var callable(): string|null */
    private $stdinReader = null;

    /** @var callable(string): array<int, string>|null */
    private $dnsResolver = null;

    public function __construct(
        private Settings $settings,
        private ProviderRegistry $providerRegistry,
        private WriterInterface $configWriter,
        private TypeListInterface $cacheTypeList,
        private EncryptorInterface $encryptor,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    /**
     * Optional STDIN reader for unit tests (kept outside DI constructor).
     *
     * @param callable(): string|null $reader
     */
    public function setStdinReader(?callable $reader): void
    {
        $this->stdinReader = $reader;
    }

    /**
     * Optional DNS resolver for deterministic endpoint validation tests.
     *
     * @param callable(string): array<int, string>|null $resolver
     */
    public function setDnsResolver(?callable $resolver): void
    {
        $this->dnsResolver = $resolver;
    }

    protected function configure()
    {
        $this->setName('blogarticle:ai:configure')
            ->setDescription('Configure BYOK AI Studio provider settings (reads API key via STDIN only)')
            ->addOption('provider', null, InputOption::VALUE_REQUIRED, 'Provider: openai|anthropic|gemini|openai_compatible')
            ->addOption('model', null, InputOption::VALUE_REQUIRED, 'Model identifier (e.g. gpt-4.1-mini, claude-sonnet-4-20250514, gemini-2.5-flash)')
            ->addOption('endpoint', null, InputOption::VALUE_REQUIRED, 'Custom HTTPS base endpoint URL (for openai_compatible)')
            ->addOption('website', null, InputOption::VALUE_REQUIRED, 'Website ID (0 or omit for Default scope)')
            ->addOption('enable', null, InputOption::VALUE_NONE, 'Enable AI provider for this scope')
            ->addOption('disable', null, InputOption::VALUE_NONE, 'Disable AI provider for this scope')
            ->addOption('daily-limit', null, InputOption::VALUE_REQUIRED, 'Daily AI request limit (1-10000)')
            ->addOption('max-tokens', null, InputOption::VALUE_REQUIRED, 'Max output tokens per request (256-16000)')
            ->addOption('api-key-stdin', null, InputOption::VALUE_NONE, 'Read API key from STDIN (recommended; never pass keys in argv)')
            ->addOption('test', null, InputOption::VALUE_NONE, 'Test provider connectivity');
        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $enableOpt = (bool) $input->getOption('enable');
        $disableOpt = (bool) $input->getOption('disable');
        if ($enableOpt && $disableOpt) {
            $output->writeln('<error>Cannot specify both --enable and --disable.</error>');
            return Command::FAILURE;
        }

        $websiteRaw = $input->getOption('website');
        $websiteId = null;
        if ($websiteRaw !== null && $websiteRaw !== '' && $websiteRaw !== '0') {
            $parsed = filter_var($websiteRaw, FILTER_VALIDATE_INT);
            if ($parsed === false || $parsed < 0) {
                $output->writeln('<error>--website must be a non-negative integer website ID.</error>');
                return Command::FAILURE;
            }
            $websiteId = $parsed > 0 ? $parsed : null;
        }

        $providerOpt = $input->getOption('provider');
        $modelOpt = $input->getOption('model');
        $endpointOpt = $input->getOption('endpoint');
        $dailyLimitOpt = $input->getOption('daily-limit');
        $maxTokensOpt = $input->getOption('max-tokens');
        $apiKeyStdin = (bool) $input->getOption('api-key-stdin');
        $testOpt = (bool) $input->getOption('test');

        $hasWrite = $providerOpt !== null
            || $modelOpt !== null
            || $endpointOpt !== null
            || $dailyLimitOpt !== null
            || $maxTokensOpt !== null
            || $enableOpt
            || $disableOpt
            || $apiKeyStdin;

        try {
            $provider = $providerOpt !== null
                ? Settings::validateProvider((string) $providerOpt)
                : $this->settings->provider($websiteId);
            if (!$this->providerRegistry->has($provider)) {
                throw new \InvalidArgumentException('Unsupported AI provider.');
            }

            $model = $modelOpt !== null ? trim((string) $modelOpt) : $this->settings->model($websiteId);
            if ($model !== '' && !Settings::isValidModel($model)) {
                throw new \InvalidArgumentException('Invalid --model identifier.');
            }

            $endpoint = $endpointOpt !== null ? trim((string) $endpointOpt) : $this->settings->customEndpoint($websiteId);
            if ($provider === 'openai_compatible') {
                if ($endpoint !== '') {
                    $endpoint = EndpointGuard::validateUrl($endpoint, false, $this->dnsResolver);
                }
            } else {
                $endpoint = '';
            }

            $dailyLimit = $this->settings->dailyRequestLimit($websiteId);
            if ($dailyLimitOpt !== null) {
                if (!is_numeric($dailyLimitOpt)) {
                    throw new \InvalidArgumentException('--daily-limit must be numeric.');
                }
                $dailyLimit = Settings::clampDailyLimit((int) $dailyLimitOpt);
            }

            $maxTokens = $this->settings->maxOutputTokens($websiteId);
            if ($maxTokensOpt !== null) {
                if (!is_numeric($maxTokensOpt)) {
                    throw new \InvalidArgumentException('--max-tokens must be numeric.');
                }
                $maxTokens = Settings::clampMaxOutputTokens((int) $maxTokensOpt);
            }

            $newApiKey = null;
            if ($apiKeyStdin) {
                $rawKey = $this->readApiKeyFromStdin();
                if ($rawKey === '') {
                    throw new \InvalidArgumentException('No API key received on STDIN.');
                }
                if (preg_match('/[\r\n]/', $rawKey)) {
                    throw new \InvalidArgumentException('API key must be a single line.');
                }
                $newApiKey = $rawKey;
            }
            $effectiveKey = $newApiKey ?? $this->settings->key($websiteId);

            $enabledFlag = $enableOpt ? true : ($disableOpt ? false : $this->settings->enabled($websiteId));
            if ($enableOpt) {
                if ($model === '') {
                    throw new \InvalidArgumentException('--model is required when enabling.');
                }
                if ($effectiveKey === '') {
                    throw new \InvalidArgumentException('An API key (--api-key-stdin or already saved) is required when enabling.');
                }
                if ($provider === 'openai_compatible' && $endpoint === '') {
                    throw new \InvalidArgumentException('--endpoint is required for openai_compatible.');
                }
            }

            $creds = new ProviderCredentials($provider, $model, $effectiveKey, $endpoint, $maxTokens, $dailyLimit);

            if ($testOpt) {
                if ($model === '' || $effectiveKey === '') {
                    throw new \InvalidArgumentException('Model and API key are required to run --test.');
                }
                if ($provider === 'openai_compatible' && $endpoint === '') {
                    throw new \InvalidArgumentException('Custom HTTPS --endpoint is required to test openai_compatible.');
                }
                $testResult = $this->providerRegistry->get($provider)->testConnection($creds);
                if (!$testResult->ok) {
                    $output->writeln(sprintf('<error>Connection test failed: %s</error>', $testResult->message));
                    return Command::FAILURE;
                }
                $output->writeln(sprintf(
                    '<info>Connection test passed</info> (%s / %s, %dms)',
                    $testResult->provider,
                    $testResult->model,
                    $testResult->latencyMs
                ));
            }

            if ($hasWrite) {
                $scope = ($websiteId !== null && $websiteId > 0)
                    ? Settings::websitesScope()
                    : Settings::defaultScope();
                $scopeId = ($websiteId !== null && $websiteId > 0) ? $websiteId : 0;

                if ($providerOpt !== null) {
                    $this->configWriter->save(Settings::PREFIX . 'provider', $provider, $scope, $scopeId);
                    if ($provider !== 'openai_compatible') {
                        $this->configWriter->save(Settings::PREFIX . 'custom_endpoint', '', $scope, $scopeId);
                    }
                }
                if ($modelOpt !== null) {
                    $this->configWriter->save(Settings::PREFIX . 'model', $model, $scope, $scopeId);
                }
                if ($endpointOpt !== null) {
                    $this->configWriter->save(Settings::PREFIX . 'custom_endpoint', $endpoint, $scope, $scopeId);
                }
                if ($dailyLimitOpt !== null) {
                    $this->configWriter->save(Settings::PREFIX . 'daily_request_limit', (string) $dailyLimit, $scope, $scopeId);
                }
                if ($maxTokensOpt !== null) {
                    $this->configWriter->save(Settings::PREFIX . 'max_output_tokens', (string) $maxTokens, $scope, $scopeId);
                }
                if ($enableOpt || $disableOpt) {
                    $this->configWriter->save(Settings::PREFIX . 'enabled', $enabledFlag ? '1' : '0', $scope, $scopeId);
                }
                if ($newApiKey !== null) {
                    $this->configWriter->save(
                        Settings::PREFIX . 'api_key',
                        (string) $this->encryptor->encrypt($newApiKey),
                        $scope,
                        $scopeId
                    );
                }
                $this->cacheTypeList->cleanType('config');
                $output->writeln('<info>AI Studio configuration saved.</info>');
            }

            $status = $hasWrite
                ? [
                    'scope' => $websiteId !== null ? 'website:' . $websiteId : 'default',
                    'enabled' => ($enabledFlag && $creds->isConfigured()) ? 'yes' : 'no',
                    'configured' => $creds->isConfigured() ? 'yes' : 'no',
                    'provider' => $provider,
                    'model' => $model !== '' ? $model : '(unset)',
                    'custom_endpoint' => $endpoint !== '' ? $endpoint : '(none)',
                    'key_hint' => Settings::maskKey($effectiveKey) ?: '(unset)',
                    'daily_request_limit' => (string) $dailyLimit,
                    'max_output_tokens' => (string) $maxTokens,
                ]
                : $this->formatSummary($this->settings->statusSummary($websiteId), $websiteId);

            foreach ($status as $label => $value) {
                $output->writeln(sprintf('<info>%s</info>: %s', $label, $value));
            }
            return Command::SUCCESS;
        } catch (\InvalidArgumentException $error) {
            $output->writeln('<error>' . $error->getMessage() . '</error>');
            return Command::FAILURE;
        } catch (\Throwable) {
            $output->writeln('<error>AI configuration failed. Check parameters and Magento environment.</error>');
            return Command::FAILURE;
        }
    }

    private function readApiKeyFromStdin(): string
    {
        if ($this->stdinReader !== null) {
            return trim((string) ($this->stdinReader)());
        }
        $raw = stream_get_contents(STDIN);
        return is_string($raw) ? trim($raw) : '';
    }

    /**
     * @param array<string, mixed> $summary
     * @return array<string, string>
     */
    private function formatSummary(array $summary, ?int $websiteId): array
    {
        return [
            'scope' => $websiteId !== null ? 'website:' . $websiteId : 'default',
            'enabled' => !empty($summary['enabled']) ? 'yes' : 'no',
            'configured' => !empty($summary['configured']) ? 'yes' : 'no',
            'provider' => (string) ($summary['provider'] ?? Settings::DEFAULT_PROVIDER),
            'model' => ($summary['model'] ?? '') !== '' ? (string) $summary['model'] : '(unset)',
            'custom_endpoint' => ($summary['custom_endpoint'] ?? '') !== '' ? (string) $summary['custom_endpoint'] : '(none)',
            'key_hint' => ($summary['key_hint'] ?? '') !== '' ? (string) $summary['key_hint'] : '(unset)',
            'daily_request_limit' => (string) ($summary['daily_request_limit'] ?? Settings::DEFAULT_DAILY_LIMIT),
            'max_output_tokens' => (string) ($summary['max_output_tokens'] ?? Settings::DEFAULT_MAX_OUTPUT_TOKENS),
        ];
    }
}
