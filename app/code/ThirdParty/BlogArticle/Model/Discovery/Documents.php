<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Discovery;

use ThirdParty\BlogArticle\Model\Config;

class Documents
{
    public function __construct(private Config $config, private Links $links)
    {
    }

    /** @param list<array<string,string>> $posts */
    public function feed(array $posts): array
    {
        $items = [];
        foreach ($posts as $post) {
            $item = [
                'id' => $post['url'],
                'url' => $post['url'],
                'title' => $post['title'],
                'content_text' => $post['summary'] !== '' ? $post['summary'] : $post['title'],
            ];
            if (isset($post['author'])) {
                $item['authors'] = [['name' => $post['author']]];
            }
            $items[] = $item + array_intersect_key($post, ['date_published' => true, 'date_modified' => true]);
        }
        return [
            'version' => 'https://jsonfeed.org/version/1.1',
            'title' => $this->blogTitle(),
            'home_page_url' => $this->links->home(),
            'feed_url' => $this->links->feed(),
            'items' => $items,
        ];
    }

    /** @param list<array<string,string>> $posts */
    public function index(array $posts): string
    {
        $lines = [
            '# ' . self::escape($this->blogTitle()),
            '',
            '> ' . (string) __('Recent public articles and their original links.'),
            '',
            '## ' . (string) __('Latest posts'),
            '',
        ];
        foreach ($posts as $post) {
            $title = self::escape($post['title']);
            $summary = $post['summary'] === '' ? '' : ': ' . self::escape($post['summary']);
            $lines[] = '- [' . $title . '](' . self::destination($post['url']) . ')' . $summary;
        }
        $lines[] = '';
        $lines[] = '## Optional';
        $lines[] = '';
        $lines[] = '- [' . (string) __('Blog') . '](' . self::destination($this->links->home()) . ')';
        $lines[] = '- [JSON Feed](' . self::destination($this->links->feed()) . ')';
        return implode("\n", $lines) . "\n";
    }

    /** @param array<string,string|bool> $post */
    public function markdown(array $post): string
    {
        $lines = [
            '# ' . self::escape($post['title']),
            '',
            '[' . (string) __('Original article') . '](' . self::destination($post['url']) . ')',
        ];
        if (isset($post['author'])) {
            $lines[] = '';
            $lines[] = (string) __('By %1', self::escape($post['author']));
        }
        if (isset($post['date_published'])) {
            $lines[] = '';
            $lines[] = (string) __('Published on %1', $post['date_published']);
        }
        if (isset($post['date_modified'])) {
            $lines[] = '';
            $lines[] = (string) __('Updated on %1', $post['date_modified']);
        }
        $lines[] = '';
        $lines[] = self::escape($post['content_text']);
        if ($post['truncated']) {
            $lines[] = '';
            $lines[] = '> ' . (string) __('Read the original article for the remaining text.');
        }
        return implode("\n", $lines) . "\n";
    }

    private function blogTitle(): string
    {
        return ArticleText::plainText($this->config->getBlogName()) ?: (string) __('Blog');
    }

    private static function destination(string $url): string
    {
        return strtr($url, ['(' => '%28', ')' => '%29', '<' => '%3C', '>' => '%3E', ' ' => '%20']);
    }

    /** Keep author text literal, including Markdown links, headings and raw HTML. */
    private static function escape(string $text): string
    {
        $text = strtr($text, [
            '\\' => '\\\\', '[' => '\\[', ']' => '\\]', '<' => '&lt;', '>' => '&gt;', '&' => '&amp;',
            '*' => '\\*', '_' => '\\_', '#' => '\\#', "\x60" => "\\\x60", '~' => '\\~', '|' => '\\|',
        ]);
        return preg_replace_callback(
            '/^( {0,3})([-+=](?=[-+=\s]|$)|\d{1,9}[.)](?=\s|$))/m',
            static fn ($match) => substr($match[0], 0, -1) . '\\' . substr($match[0], -1),
            $text
        ) ?? '';
    }
}
