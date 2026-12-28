<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;

/**
 * Prepare the configured Magento export directory or an explicit CLI destination.
 */
class CsvExportPath
{
    /**
     * Resolve the CSV destination, allowing concurrent exports to create the same directory.
     *
     * @param Filesystem $filesystem
     * @param string|null $absolutePath
     * @param string $prefix
     * @return string
     * @throws LocalizedException
     */
    public static function resolve(Filesystem $filesystem, ?string $absolutePath, string $prefix): string
    {
        $path = trim((string) $absolutePath);
        if ($path === '') {
            $var = $filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
            $var->create('export');
            return $var->getAbsolutePath('export/' . $prefix . '_' . date('Ymd_His') . '.csv');
        }
        $dir = dirname($path);
        if (!is_dir($dir)) {
            try {
                mkdir($dir, 0775, true);
            } catch (\Exception $error) {
                if (!is_dir($dir)) {
                    throw new LocalizedException(__('Cannot create export directory: %1', $dir), $error);
                }
            }
            if (!is_dir($dir)) {
                throw new LocalizedException(__('Cannot create export directory: %1', $dir));
            }
        }
        return $path;
    }
}
