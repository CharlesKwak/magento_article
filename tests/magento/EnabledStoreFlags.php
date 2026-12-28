<?php
declare(strict_types=1);

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Enable named current-store flags for this test only. Magento 2.4.9's
 * MutableScopeConfig indexes a null scope code when reading these on PHP 8.5.
 */
final class EnabledStoreFlags implements ScopeConfigInterface
{
    public function __construct(private ScopeConfigInterface $config, private array $paths)
    {
    }

    public function getValue($path = null, $scopeType = self::SCOPE_TYPE_DEFAULT, $scopeCode = null)
    {
        if ($scopeType === ScopeInterface::SCOPE_STORE && $scopeCode === null && in_array($path, $this->paths, true)) {
            return 1;
        }
        return $this->config->getValue($path, $scopeType, $scopeCode);
    }

    public function isSetFlag($path, $scopeType = self::SCOPE_TYPE_DEFAULT, $scopeCode = null)
    {
        return (bool) $this->getValue($path, $scopeType, $scopeCode);
    }
}
