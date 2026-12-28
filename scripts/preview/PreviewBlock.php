<?php
declare(strict_types=1);

use ThirdParty\BlogArticle\Model\Post;

final class Rows extends ArrayObject
{
    public function getSize(): int { return count($this); }
}

/** Supply fixture data to unmodified storefront templates without running Magento. */
final class PreviewBlock
{
    public ?Post $post = null;
    public string $title = '';
    public array $posts = [];

    public function __construct(
        private string $language,
        private array $categories,
        private array $tags,
        private string $templates
    ) {
    }

    public function getTemplateFile(string $template): string
    {
        $path = str_replace('ThirdParty_BlogArticle::', '', $template);
        if (!preg_match('~^[a-zA-Z0-9_/-]+\.phtml$~D', $path)) {
            throw new InvalidArgumentException("Invalid template $path");
        }
        return $this->templates . '/' . $path;
    }

    public function fetchView(string $file): string
    {
        $block = $this;
        ob_start();
        include $file;
        return ob_get_clean();
    }

    public function render(string $template): string
    {
        return $this->fetchView($this->getTemplateFile($template . '.phtml'));
    }

    public function escapeHtml($s) { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    public function escapeHtmlAttr($s) { return $this->escapeHtml($s); }
    public function escapeUrl($s) { return $this->escapeHtml($s); }
    public function formatDate($date) { return date($this->language === 'ko' ? 'Y년 n월 j일' : 'M j, Y', strtotime($date)); }
    public function getListPageTitle() { return $this->language === 'ko' ? '저널' : 'Journal'; }
    public function getPosts() { return new Rows($this->posts); }
    public function getPost() { return $this->post; }
    public function getDesignTheme(): string { return ''; }
    public function getTotalCount() { return count($this->posts); }
    public function hasPager() { return false; }
    public function getSearchQuery() { return ''; }
    public function getListFilters() { return []; }
    public function getCategoryIdFilter() { return null; }
    public function getTagIdFilter() { return null; }
    public function getFilterDescription() { return ''; }
    public function getFaqItems(): array { return []; }
    public function getRssUrl() { return ''; }
    public function getSearchFormAction() { return '#list'; }
    public function isAutocompleteEnabled() { return false; }
    public function getListSort() { return 'newest'; }
    public function getActiveCategories() { return $this->options($this->categories); }
    public function getActiveTags() { return $this->options($this->tags); }

    private function options(array $names): array
    {
        $rows = [];
        foreach ($names as $key => $name) {
            $rows[] = new Post(['name' => $name, 'url_key' => $key, 'id' => count($rows) + 1]);
        }
        return $rows;
    }

    public function getCategoryFilterUrl($key) { return '#list?category=' . $key; }
    public function getTagFilterUrl($key) { return '#list?tag=' . $key; }
    public function getPostUrl($post) { return '#post-' . $post->getId(); }
    public function getCategoryName($post = null) { return $this->categories[($post ?? $this->post)->getCategory()]; }
    public function getTagNames($post) { return array_map(fn($key) => $this->tags[$key], $post->getLabels()); }
    public function getExcerpt($post) { return $post->getExcerpt(); }
    public function getFeaturedImageDimensions($post = null) { return ($post ?? $this->post)->getDimensions(); }
    public function isLazyLoadImagesEnabled() { return true; }
    public function getFeaturedImageUrl($post = null) { return ($post ?? $this->post)->getCover(); }
    public function getBlockTitle() { return $this->title; }

    public function getMonths(): array
    {
        $counts = array_count_values(array_map(fn($p) => substr($p->getPublishedAt(), 0, 7), $this->posts));
        $months = [];
        foreach ($counts as $month => $count) {
            $months[] = [
                'count' => $count,
                'label' => date($this->language === 'ko' ? 'Y년 n월' : 'F Y', strtotime($month . '-01')),
                'url' => '#list?month=' . $month,
            ];
        }
        return $months;
    }

    public function getRelatedPosts(): array
    {
        return array_filter($this->posts, fn($p) => $p !== $this->post && $p->getCategory() === $this->post->getCategory());
    }

    public function isReadingMode() { return false; }
    public function isReadingProgressEnabled() { return false; }
    public function isPreviewMode() { return false; }
    public function isReadingModeLinkEnabled() { return false; }
    public function getListUrl() { return '#list'; }

    public function getTags(): array
    {
        return array_map(
            fn($key) => ['name' => $this->tags[$key], 'url' => $this->getTagFilterUrl($key)],
            $this->post->getLabels()
        );
    }

    public function getShareLinks() { return []; }
    public function getPreviousPost() { return $this->posts[array_search($this->post, $this->posts, true) + 1] ?? null; }
    public function getNextPost() { return $this->posts[array_search($this->post, $this->posts, true) - 1] ?? null; }
    public function getCategoryUrl() { return $this->getCategoryFilterUrl($this->post->getCategory()); }
    public function getAuthorName() { return $this->post->getAuthor(); }
    public function getAuthorUrl() { return ''; }
    public function getReadingMinutes() { return 1; }

    public function getTocItems(): array
    {
        $items = [];
        foreach ($this->post->getSections() as $i => [$heading]) {
            $items[] = ['level' => 2, 'text' => $heading, 'id' => 'section-' . $this->post->getId() . '-' . $i];
        }
        return $items;
    }

    public function getPreparedContentHtml(): string
    {
        $html = '<p>' . $this->escapeHtml($this->post->getExcerpt()) . '</p>';
        foreach ($this->getTocItems() as $i => $item) {
            $html .= '<h2 id="' . $item['id'] . '">' . $this->escapeHtml($item['text']) . '</h2><p>' .
                $this->escapeHtml($this->post->getSections()[$i][1]) . '</p>';
        }
        return $html;
    }

    public function getProductCardsHtml(): string { return ''; }
    public function isCommentsEnabled() { return false; }
}
