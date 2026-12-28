<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Console\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use ThirdParty\BlogArticle\Model\Mcp\Protocol;
use ThirdParty\BlogArticle\Model\Mcp\Server;

/**
 * bin/magento blogarticle:mcp:serve [--website=ID] [--allow-draft-writes]
 *
 * Stdio JSON-RPC 2.0 MCP server. Reads newline-delimited JSON-RPC messages from STDIN,
 * writes single-line JSON responses to STDOUT, and emits diagnostics only to STDERR.
 */
class McpServeCommand extends Command
{
    public const MAX_LINE_BYTES = 262144;

    private const OPTION_WEBSITE = 'website';
    private const OPTION_ALLOW_DRAFT_WRITES = 'allow-draft-writes';

    /** @var resource|null */
    private $inputStream = null;

    /** @var resource|null */
    private $outputStream = null;

    /** @var resource|null */
    private $errorStream = null;

    public function __construct(
        private Server $server,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    /**
     * Inject custom streams (primarily for automated tests).
     *
     * @param resource|null $inputStream
     * @param resource|null $outputStream
     * @param resource|null $errorStream
     */
    public function setStreams($inputStream = null, $outputStream = null, $errorStream = null): self
    {
        $this->inputStream = $inputStream;
        $this->outputStream = $outputStream;
        $this->errorStream = $errorStream;
        return $this;
    }

    protected function configure(): void
    {
        $this->setName('blogarticle:mcp:serve')
            ->setDescription('Run the Forma Editorial Studio MCP server over stdio (JSON-RPC 2.0)')
            ->addOption(
                self::OPTION_WEBSITE,
                null,
                InputOption::VALUE_REQUIRED,
                'Optional Magento website ID scope for MCP settings'
            )
            ->addOption(
                self::OPTION_ALLOW_DRAFT_WRITES,
                null,
                InputOption::VALUE_NONE,
                'Explicitly allow draft-only blog_save_draft writes for this stdio session'
            );
        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $in = $this->inputStream ?? (defined('STDIN') ? STDIN : fopen('php://stdin', 'rb'));
        $out = $this->outputStream ?? (defined('STDOUT') ? STDOUT : fopen('php://stdout', 'wb'));
        $err = $this->errorStream ?? (defined('STDERR') ? STDERR : fopen('php://stderr', 'wb'));

        if (!is_resource($in) || !is_resource($out)) {
            $this->writeError($err, 'Unable to open stdio streams for MCP server.');
            return Command::FAILURE;
        }

        $websiteOption = $input->getOption(self::OPTION_WEBSITE);
        $websiteId = null;
        if ($websiteOption !== null && $websiteOption !== '') {
            $parsed = filter_var($websiteOption, FILTER_VALIDATE_INT);
            if ($parsed === false || $parsed < 1) {
                $this->writeError($err, 'Invalid --website option; expected a positive integer ID.');
                return Command::FAILURE;
            }
            $websiteId = (int) $parsed;
        }

        $context = [
            'transport' => 'stdio',
            'website_id' => $websiteId,
        ];
        if ((bool) $input->getOption(self::OPTION_ALLOW_DRAFT_WRITES)) {
            $context['allow_draft_writes'] = true;
        }

        return $this->serveStreams($in, $out, $err, $context);
    }

    /**
     * Process newline-delimited JSON-RPC 2.0 requests from $in and write responses to $out.
     *
     * @param resource $in
     * @param resource $out
     * @param resource|null $err
     * @param array<string, mixed> $context
     */
    public function serveStreams($in, $out, $err = null, array $context = []): int
    {
        $context['transport'] = $context['transport'] ?? 'stdio';

        while (!feof($in)) {
            $line = fgets($in);
            if ($line === false) {
                break;
            }

            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }

            if (strlen($trimmed) > self::MAX_LINE_BYTES) {
                $this->writeError($err, 'Rejected oversized JSON-RPC stdio line.');
                $errorPayload = Protocol::encode(Protocol::error(
                    null,
                    Protocol::INVALID_REQUEST,
                    'Request exceeds maximum allowed size.'
                ));
                fwrite($out, $errorPayload . "\n");
                fflush($out);
                continue;
            }

            try {
                $response = $this->server->handleJson($trimmed, $context);
                if ($response !== null) {
                    fwrite($out, $response . "\n");
                    fflush($out);
                }
            } catch (\Throwable $exception) {
                $this->writeError($err, 'MCP stdio dispatch error: ' . $exception->getMessage());
                $errorPayload = Protocol::encode(Protocol::error(
                    null,
                    Protocol::INTERNAL_ERROR,
                    'Internal MCP server error.'
                ));
                fwrite($out, $errorPayload . "\n");
                fflush($out);
            }
        }

        return Command::SUCCESS;
    }

    /**
     * @param resource|null $err
     */
    private function writeError($err, string $message): void
    {
        if (is_resource($err)) {
            fwrite($err, '[blogarticle:mcp:serve] ' . $message . "\n");
            fflush($err);
        }
    }
}
