<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;

class Settings
{
    private const PREFIX = 'blogarticle/assistant/';

    public function __construct(private ScopeConfigInterface $scope, private EncryptorInterface $encryptor)
    {
    }

    public function enabled(): bool
    {
        return $this->scope->isSetFlag(self::PREFIX . 'enabled')
            && $this->model() !== ''
            && trim((string) $this->scope->getValue(self::PREFIX . 'api_key')) !== '';
    }

    public function model(): string
    {
        $name = trim((string) $this->scope->getValue(self::PREFIX . 'model'));
        return preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._:-]{0,120}$/D', $name) ? $name : '';
    }

    public function key(): string
    {
        return trim((string) $this->encryptor->decrypt((string) $this->scope->getValue(self::PREFIX . 'api_key')));
    }
}
