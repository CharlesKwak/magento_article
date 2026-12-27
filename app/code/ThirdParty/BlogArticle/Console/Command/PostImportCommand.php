<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Console\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Formatter\OutputFormatter;
use ThirdParty\BlogArticle\Model\Import\RedirectManifest;
use ThirdParty\BlogArticle\Model\Import\RedirectMigration;
use ThirdParty\BlogArticle\Model\PostCsvImporter;

/**
 * bin/magento blogarticle:post:import path/to/posts.csv
 */
class PostImportCommand extends Command
{
    private PostCsvImporter $importer;

    public function __construct(PostCsvImporter $importer, private RedirectMigration $redirects, ?string $name = null)
    {
        $this->importer = $importer;
        parent::__construct($name);
    }

    protected function configure()
    {
        $this->setName('blogarticle:post:import')
            ->setDescription('Import post CSVs or manage redirects from a reviewed manifest')
            ->addArgument('file', InputArgument::REQUIRED, 'Absolute or relative path to CSV')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Validate without changing Magento data')
            ->addOption(
                'update',
                'u',
                InputOption::VALUE_NONE,
                'Update existing posts matched by url_key instead of failing'
            )
            ->addOption(
                'format',
                'f',
                InputOption::VALUE_REQUIRED,
                'CSV column format: native|wordpress|magefan|mageplaza',
                'native'
            )
            ->addOption('media-map', null, InputOption::VALUE_REQUIRED, 'JSON map of source images to target URLs or media paths')
            ->addOption('redirect-map', null, InputOption::VALUE_REQUIRED, 'Write a new 301 manifest CSV, including during dry runs')
            ->addOption('redirects', null, InputOption::VALUE_REQUIRED, 'Process a manifest instead of posts: apply|rollback')
            ->addOption('store-id', null, InputOption::VALUE_REQUIRED, 'Target storefront ID for the redirect manifest')
            ->addOption('source-prefix', null, InputOption::VALUE_REQUIRED, 'Approved legacy path prefix for redirects');
        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $file = trim((string) $input->getArgument('file'));
        if ($file === '') {
            $output->writeln('<error>File path is required.</error>');
            return Command::FAILURE;
        }
        if ($file[0] !== '/' && !(strlen($file) > 2 && $file[1] === ':')) {
            // relative to CWD
            $file = getcwd() . DIRECTORY_SEPARATOR . $file;
        }

        $dryRun = (bool) $input->getOption('dry-run');
        $update = (bool) $input->getOption('update');
        $format = (string) $input->getOption('format');

        if ($dryRun) {
            $output->writeln('<comment>Dry run, Magento data will not change.</comment>');
        }
        try {
            $operation = $input->getOption('redirects');
            $map = $input->getOption('redirect-map');
            $media = $input->getOption('media-map');
            $store = $input->getOption('store-id');
            $prefix = $input->getOption('source-prefix');
            if ($operation !== null) {
                if ($map !== null || $media !== null || $update || $format !== 'native') {
                    throw new \InvalidArgumentException('Separate redirect operations from post imports.');
                }
                $id = filter_var($store, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $count = $this->redirects->run($file, $operation, (int) $id, (string) $prefix, $dryRun);
                $output->writeln(sprintf('<info>%s redirects: %d change(s).</info>', $operation, $count));
                return Command::SUCCESS;
            }
            if ($store !== null || $prefix !== null) {
                throw new \InvalidArgumentException('Store ID and source prefix require --redirects.');
            }
            if ($map !== null && (file_exists($map) || !is_writable(dirname($map))
                || !str_ends_with(strtolower($map), '.csv') || str_contains($map, '://'))
            ) {
                throw new \InvalidArgumentException('Choose a new, writable local .csv path for the redirect map.');
            }
            $images = [];
            if ($media !== null) {
                if (str_contains($media, '://') || !is_file($media) || !is_readable($media)) {
                    throw new \InvalidArgumentException('Choose a local, readable JSON image map.');
                }
                $images = json_decode((string) file_get_contents($media), true, 32, JSON_THROW_ON_ERROR);
                if (!is_array($images) || array_is_list($images)) {
                    throw new \InvalidArgumentException('Image map must be a nonempty JSON object.');
                }
            }
            $result = $this->importer->import($file, $dryRun, $update, $format, $images);
            if ($map !== null && !$result['errors']) {
                RedirectManifest::write($map, $result['redirects']);
                $output->writeln(sprintf('<info>Exported %d redirect(s).</info>', count($result['redirects'])));
            }
        } catch (\Exception $e) {
            $output->writeln('<error>Import failed: ' . OutputFormatter::escape($e->getMessage()) . '</error>');
            return Command::FAILURE;
        }

        $output->writeln(sprintf(
            '<info>Import complete: created=%d, updated=%d, skipped=%d.</info>',
            $result['created'],
            $result['updated'],
            $result['skipped']
        ));
        foreach ($result['errors'] as $error) {
            $output->writeln('<error>' . OutputFormatter::escape($error) . '</error>');
        }

        return $result['errors'] ? Command::FAILURE : Command::SUCCESS;
    }
}
