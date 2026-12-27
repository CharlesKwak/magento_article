<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Analytics;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Stdlib\CookieManagerInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

class Consent
{
    public function __construct(
        private ScopeConfigInterface $config,
        private StoreManagerInterface $stores,
        private CookieManagerInterface $cookies,
        private Http $request
    ) {
    }

    public function enabled(): bool
    {
        return $this->config->isSetFlag('blogarticle/analytics/enabled', ScopeInterface::SCOPE_STORE);
    }

    public function allowed(): bool
    {
        if (!$this->enabled() || (string) $this->request->getHeader('Sec-GPC') === '1'
            || (string) $this->request->getHeader('DNT') === '1'
        ) {
            return false;
        }
        return self::granted(
            (int) $this->stores->getStore()->getWebsiteId(),
            $this->cookies->getCookie('user_allowed_save_cookie'),
            $this->cookies->getCookie('blog_analytics_consent'),
            $this->config->isSetFlag('web/cookie/cookie_restriction', ScopeInterface::SCOPE_STORE)
        );
    }

    /** A merchant's explicit choice takes precedence. Never bypass native cookie restrictions. */
    public static function granted(int $website, ?string $native, ?string $custom, bool $restricted): bool
    {
        $magento = json_decode((string) $native, true, 4);
        $optIn = is_array($magento) && ($magento[$website] ?? null) === 1;
        if ($website <= 0 || ($restricted && !$optIn)) {
            return false;
        }
        if ($custom === null) {
            return $optIn;
        }
        $policy = json_decode($custom, true, 4);
        return is_array($policy) && ($policy[$website] ?? null) === 1;
    }
}
