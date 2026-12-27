<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;
use ThirdParty\BlogArticle\Model\Discovery\RobotsPolicy;

class Config
{
    public const XML_PATH_BLOG_NAME = 'blogarticle/general/blog_name';
    public const XML_PATH_SHOW_TOP_MENU = 'blogarticle/general/show_top_menu';
    public const XML_PATH_SHOW_FOOTER_LINK = 'blogarticle/general/show_footer_link';
    public const XML_PATH_PAGE_SIZE = 'blogarticle/list/page_size';
    public const XML_PATH_AUTOCOMPLETE = 'blogarticle/list/autocomplete_enabled';
    public const XML_PATH_LIST_SORT = 'blogarticle/list/default_sort';
    public const XML_PATH_LIST_META_TITLE = 'blogarticle/seo/list_meta_title';
    public const XML_PATH_LIST_META_DESCRIPTION = 'blogarticle/seo/list_meta_description';
    public const XML_PATH_SEO_HREFLANG = 'blogarticle/seo/hreflang_enabled';
    public const XML_PATH_SEO_AMPHTML = 'blogarticle/seo/amphtml_enabled';
    public const XML_PATH_SEO_AMPHTML_PATTERN = 'blogarticle/seo/amphtml_url_pattern';
    public const XML_PATH_SEO_FAQ_ENABLED = 'blogarticle/seo/list_faq_schema_enabled';
    public const XML_PATH_SEO_FAQ_JSON = 'blogarticle/seo/list_faq_schema_json';
    public const XML_PATH_DISCOVERY_FEEDS = 'blogarticle/discovery/feeds_enabled';
    public const XML_PATH_WEBMCP = 'blogarticle/discovery/webmcp_enabled';
    public const XML_PATH_READING_MODE = 'blogarticle/display/reading_mode_link';
    public const XML_PATH_LAZY_LOAD = 'blogarticle/display/lazy_load_images';
    public const XML_PATH_TOC_ENABLED = 'blogarticle/display/toc_enabled';
    public const XML_PATH_TOC_MIN_HEADINGS = 'blogarticle/display/toc_min_headings';
    public const XML_PATH_SIDEBAR_ENABLED = 'blogarticle/sidebar/enabled';
    public const XML_PATH_SIDEBAR_RECENT_COUNT = 'blogarticle/sidebar/recent_count';
    public const XML_PATH_SIDEBAR_SHOW_SEARCH = 'blogarticle/sidebar/show_search';
    public const XML_PATH_SIDEBAR_MOST_VIEWED = 'blogarticle/sidebar/show_most_viewed';
    public const XML_PATH_SIDEBAR_MOST_VIEWED_COUNT = 'blogarticle/sidebar/most_viewed_count';
    public const XML_PATH_SIDEBAR_ARCHIVE = 'blogarticle/sidebar/show_archive';
    public const XML_PATH_SIDEBAR_ARCHIVE_LIMIT = 'blogarticle/sidebar/archive_limit';
    public const XML_PATH_SIDEBAR_RECENT_COMMENTS = 'blogarticle/sidebar/show_recent_comments';
    public const XML_PATH_SIDEBAR_RECENT_COMMENTS_COUNT = 'blogarticle/sidebar/recent_comments_count';
    public const XML_PATH_RELATED_POSTS_LIMIT = 'blogarticle/display/related_posts_limit';
    public const XML_PATH_READING_PROGRESS = 'blogarticle/display/reading_progress';
    public const XML_PATH_PREVIEW_TTL_HOURS = 'blogarticle/display/preview_token_ttl_hours';
    public const XML_PATH_SHARE_LINKS = 'blogarticle/display/show_share_links';
    public const XML_PATH_PRODUCT_RELATED_ENABLED = 'blogarticle/catalog/show_related_posts';
    public const XML_PATH_PRODUCT_RELATED_LIMIT = 'blogarticle/catalog/related_posts_limit';
    public const XML_PATH_COMMENTS_ENABLED = 'blogarticle/comments/enabled';
    public const XML_PATH_COMMENTS_AUTO_APPROVE = 'blogarticle/comments/auto_approve';
    public const XML_PATH_COMMENTS_SPAM = 'blogarticle/comments/spam_protection';
    public const XML_PATH_COMMENTS_MIN_SECONDS = 'blogarticle/comments/min_submit_seconds';
    public const XML_PATH_COMMENTS_NOTIFY = 'blogarticle/comments/notify_enabled';
    public const XML_PATH_COMMENTS_NOTIFY_EMAIL = 'blogarticle/comments/notify_email';
    public const XML_PATH_RECAPTCHA_ENABLED = 'blogarticle/comments/recaptcha_enabled';
    public const XML_PATH_RECAPTCHA_SITE_KEY = 'blogarticle/comments/recaptcha_site_key';
    public const XML_PATH_RECAPTCHA_SECRET_KEY = 'blogarticle/comments/recaptcha_secret_key';
    public const XML_PATH_RECAPTCHA_MIN_SCORE = 'blogarticle/comments/recaptcha_min_score';
    public const XML_PATH_UPLOAD_MAX_KB = 'blogarticle/media/max_upload_kb';

    private ScopeConfigInterface $scopeConfig;
    private EncryptorInterface $encryptor;

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        EncryptorInterface $encryptor
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->encryptor = $encryptor;
    }

    public function getBlogName(?int $storeId = null): string
    {
        $name = trim((string) $this->scopeConfig->getValue(
            self::XML_PATH_BLOG_NAME,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
        return $name !== '' ? $name : (string) __('Blog');
    }

    public function getDefaultRobots(?int $storeId = null): string
    {
        return (string) $this->scopeConfig->getValue(
            'design/search_engine_robots/default_robots',
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function allowsDiscovery(?int $storeId = null): bool
    {
        return RobotsPolicy::allowsDiscovery($this->getDefaultRobots($storeId));
    }

    public function isDiscoveryFeedsEnabled(?int $storeId = null): bool
    {
        return $this->allowsDiscovery($storeId)
            && $this->scopeConfig->isSetFlag(self::XML_PATH_DISCOVERY_FEEDS, ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function isWebMcpEnabled(?int $storeId = null): bool
    {
        return $this->allowsDiscovery($storeId)
            && $this->scopeConfig->isSetFlag(self::XML_PATH_WEBMCP, ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function isShowTopMenu(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_SHOW_TOP_MENU,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function isShowFooterLink(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_SHOW_FOOTER_LINK,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function isAutocompleteEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_AUTOCOMPLETE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function getPageSize(?int $storeId = null): int
    {
        $size = (int) $this->scopeConfig->getValue(
            self::XML_PATH_PAGE_SIZE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        if ($size < 1) {
            return 5;
        }
        return min(50, $size);
    }

    /**
     * Default storefront list sort: newest|oldest|title_asc|title_desc|most_viewed.
     */
    public function getDefaultListSort(?int $storeId = null): string
    {
        $sort = strtolower(trim((string) $this->scopeConfig->getValue(
            self::XML_PATH_LIST_SORT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        )));
        $allowed = Source\ListSort::allowed();
        if ($sort === '' || !in_array($sort, $allowed, true)) {
            return Source\ListSort::NEWEST;
        }
        return $sort;
    }

    public function getListMetaTitle(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(
            self::XML_PATH_LIST_META_TITLE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    public function getListMetaDescription(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(
            self::XML_PATH_LIST_META_DESCRIPTION,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    public function isHreflangEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_SEO_HREFLANG,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function isReadingModeLinkEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_READING_MODE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function isLazyLoadImagesEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_LAZY_LOAD,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function isTocEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_TOC_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Minimum heading count before the table of contents is shown (1–20).
     */
    public function getTocMinHeadings(?int $storeId = null): int
    {
        $n = (int) $this->scopeConfig->getValue(
            self::XML_PATH_TOC_MIN_HEADINGS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        if ($n < 1) {
            return 2;
        }
        return min(20, $n);
    }

    public function isAmpHtmlEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_SEO_AMPHTML,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Pattern may include {url_key} and {base_url}. Empty disables amphtml output.
     */
    public function getAmpHtmlUrlPattern(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(
            self::XML_PATH_SEO_AMPHTML_PATTERN,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    public function isListFaqSchemaEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_SEO_FAQ_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Optional custom FAQ entries as JSON array: [{"question":"...","answer":"..."}]
     *
     * @return array<int, array{question:string,answer:string}>
     */
    public function getListFaqSchemaItems(?int $storeId = null): array
    {
        $raw = trim((string) $this->scopeConfig->getValue(
            self::XML_PATH_SEO_FAQ_JSON,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }
        $items = [];
        foreach ($decoded as $row) {
            if (!is_array($row)) {
                continue;
            }
            $q = trim((string) ($row['question'] ?? $row['q'] ?? ''));
            $a = trim((string) ($row['answer'] ?? $row['a'] ?? ''));
            if ($q === '' || $a === '') {
                continue;
            }
            $items[] = ['question' => $q, 'answer' => $a];
        }
        return $items;
    }

    public function isSidebarEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_SIDEBAR_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function getSidebarRecentCount(?int $storeId = null): int
    {
        $n = (int) $this->scopeConfig->getValue(
            self::XML_PATH_SIDEBAR_RECENT_COUNT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        if ($n < 1) {
            return 5;
        }
        return min(20, $n);
    }

    public function isSidebarSearchEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_SIDEBAR_SHOW_SEARCH,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function isMostViewedEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_SIDEBAR_MOST_VIEWED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function getMostViewedCount(?int $storeId = null): int
    {
        $n = (int) $this->scopeConfig->getValue(
            self::XML_PATH_SIDEBAR_MOST_VIEWED_COUNT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        if ($n < 1) {
            return 5;
        }
        return min(20, $n);
    }

    public function isArchiveSidebarEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_SIDEBAR_ARCHIVE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function getArchiveSidebarLimit(?int $storeId = null): int
    {
        $n = (int) $this->scopeConfig->getValue(
            self::XML_PATH_SIDEBAR_ARCHIVE_LIMIT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        if ($n < 1) {
            return 12;
        }
        return min(60, $n);
    }

    public function isRecentCommentsSidebarEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_SIDEBAR_RECENT_COMMENTS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function getRecentCommentsSidebarCount(?int $storeId = null): int
    {
        $n = (int) $this->scopeConfig->getValue(
            self::XML_PATH_SIDEBAR_RECENT_COMMENTS_COUNT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        if ($n < 1) {
            return 5;
        }
        return min(20, $n);
    }

    /**
     * Related posts count on post detail (1–20).
     */
    public function getRelatedPostsLimit(?int $storeId = null): int
    {
        $n = (int) $this->scopeConfig->getValue(
            self::XML_PATH_RELATED_POSTS_LIMIT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        if ($n < 1) {
            return 3;
        }
        return min(20, $n);
    }

    public function isReadingProgressEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_READING_PROGRESS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Draft/scheduled storefront preview token lifetime in seconds (1–168 hours → seconds).
     */
    public function getPreviewTokenTtlSeconds(?int $storeId = null): int
    {
        $hours = (int) $this->scopeConfig->getValue(
            self::XML_PATH_PREVIEW_TTL_HOURS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        if ($hours < 1) {
            $hours = 48;
        }
        $hours = min(168, $hours);
        return $hours * 3600;
    }

    public function isShareLinksEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_SHARE_LINKS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function isProductRelatedPostsEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_PRODUCT_RELATED_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function getProductRelatedPostsLimit(?int $storeId = null): int
    {
        $n = (int) $this->scopeConfig->getValue(
            self::XML_PATH_PRODUCT_RELATED_LIMIT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        if ($n < 1) {
            return 5;
        }
        return min(20, $n);
    }

    public function isCommentsEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_COMMENTS_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function isCommentsAutoApprove(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_COMMENTS_AUTO_APPROVE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function isCommentSpamProtectionEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_COMMENTS_SPAM,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function getCommentMinSubmitSeconds(?int $storeId = null): int
    {
        $v = (int) $this->scopeConfig->getValue(
            self::XML_PATH_COMMENTS_MIN_SECONDS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return max(0, min(120, $v));
    }

    public function isCommentNotifyEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_COMMENTS_NOTIFY,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function getCommentNotifyEmail(?int $storeId = null): string
    {
        $email = trim((string) $this->scopeConfig->getValue(
            self::XML_PATH_COMMENTS_NOTIFY_EMAIL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
        if ($email !== '') {
            return $email;
        }
        return trim((string) $this->scopeConfig->getValue(
            'trans_email/ident_general/email',
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    public function isRecaptchaEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_RECAPTCHA_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function getRecaptchaSiteKey(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(
            self::XML_PATH_RECAPTCHA_SITE_KEY,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    public function getRecaptchaSecretKey(?int $storeId = null): string
    {
        $value = trim((string) $this->scopeConfig->getValue(
            self::XML_PATH_RECAPTCHA_SECRET_KEY,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
        if ($value === '') {
            return '';
        }
        // Encrypted backend stores ciphertext; decrypt when possible
        try {
            $decrypted = $this->encryptor->decrypt($value);
            if (is_string($decrypted) && $decrypted !== '') {
                return trim($decrypted);
            }
        } catch (\Exception $e) {
            // fall through to raw value
        }
        return $value;
    }

    public function getRecaptchaMinScore(?int $storeId = null): float
    {
        $score = (float) $this->scopeConfig->getValue(
            self::XML_PATH_RECAPTCHA_MIN_SCORE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        if ($score <= 0 || $score > 1) {
            return 0.5;
        }
        return $score;
    }

    public function getMaxUploadKb(?int $storeId = null): int
    {
        $kb = (int) $this->scopeConfig->getValue(
            self::XML_PATH_UPLOAD_MAX_KB,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        if ($kb < 100) {
            return 2048;
        }
        return min(10240, $kb);
    }
}
