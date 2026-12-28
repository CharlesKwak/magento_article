<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial\Studio;

/**
 * Curated Forma editorial design presets aligned with blogarticle-base.css custom properties.
 */
final class DesignPresets
{
    public const DEFAULT_PRESET = 'forma';

    private const PRESETS = [
        'forma' => [
            'id' => 'forma',
            'label' => 'Forma Editorial Default',
            'description' => 'Balanced editorial serif headings on warm off-white paper with deep olive-forest accents.',
            'tokens' => [
                '--blog-ink' => '#262d1d',
                '--blog-text' => '#383c33',
                '--blog-muted' => '#565c50',
                '--blog-accent' => '#374929',
                '--blog-hover' => '#161f10',
                '--blog-control' => '#565f4d',
                '--blog-paper' => '#faf9f9',
                '--blog-surface' => '#efeee8',
                '--blog-line' => '#cacbc2',
                '--blog-mark' => '#ffdf86',
                '--blog-error' => '#92233a',
                '--blog-serif' => 'Georgia, "Times New Roman", "Batang", serif',
                '--blog-sans' => 'Arial, "Malgun Gothic", sans-serif',
            ],
        ],
        'warm-linen' => [
            'id' => 'warm-linen',
            'label' => 'Warm Linen',
            'description' => 'Soft parchment canvas with terracotta-umber accents suited to craft, home, and lifestyle guides.',
            'tokens' => [
                '--blog-ink' => '#2b2118',
                '--blog-text' => '#3d332a',
                '--blog-muted' => '#665a4e',
                '--blog-accent' => '#8c4a27',
                '--blog-hover' => '#5e2f16',
                '--blog-control' => '#745943',
                '--blog-paper' => '#fbf7f1',
                '--blog-surface' => '#f2e9dc',
                '--blog-line' => '#d8cbb8',
                '--blog-mark' => '#f7d794',
                '--blog-error' => '#9b2226',
                '--blog-serif' => 'Georgia, "Times New Roman", "Batang", serif',
                '--blog-sans' => 'Arial, "Malgun Gothic", sans-serif',
            ],
        ],
        'crisp-commerce' => [
            'id' => 'crisp-commerce',
            'label' => 'Crisp Commerce',
            'description' => 'Bright white canvas with slate-navy typography and clear cobalt links built for technical buying guides.',
            'tokens' => [
                '--blog-ink' => '#132238',
                '--blog-text' => '#27364b',
                '--blog-muted' => '#526277',
                '--blog-accent' => '#1d4ed8',
                '--blog-hover' => '#1e3a8a',
                '--blog-control' => '#3b5170',
                '--blog-paper' => '#ffffff',
                '--blog-surface' => '#f3f6fa',
                '--blog-line' => '#d5dee9',
                '--blog-mark' => '#fde68a',
                '--blog-error' => '#b91c1c',
                '--blog-serif' => 'Georgia, "Times New Roman", "Batang", serif',
                '--blog-sans' => 'Arial, "Malgun Gothic", sans-serif',
            ],
        ],
        'minimal-mono' => [
            'id' => 'minimal-mono',
            'label' => 'Minimal Mono',
            'description' => 'High-contrast monochrome gallery aesthetic with crisp hairline rules and neutral stone surfaces.',
            'tokens' => [
                '--blog-ink' => '#111111',
                '--blog-text' => '#262626',
                '--blog-muted' => '#595959',
                '--blog-accent' => '#1f1f1f',
                '--blog-hover' => '#000000',
                '--blog-control' => '#404040',
                '--blog-paper' => '#fafafa',
                '--blog-surface' => '#efefef',
                '--blog-line' => '#cccccc',
                '--blog-mark' => '#e5e5e5',
                '--blog-error' => '#991b1b',
                '--blog-serif' => 'Georgia, "Times New Roman", "Batang", serif',
                '--blog-sans' => 'Arial, "Malgun Gothic", sans-serif',
            ],
        ],
    ];

    /**
     * @return array<string, array{id: string, label: string, description: string, tokens: array<string, string>}>
     */
    public static function all(): array
    {
        return self::PRESETS;
    }

    public static function normalize(?string $preset): string
    {
        $key = strtolower(trim((string) $preset));
        return isset(self::PRESETS[$key]) ? $key : self::DEFAULT_PRESET;
    }

    public static function isValid(?string $preset): bool
    {
        $key = strtolower(trim((string) $preset));
        return isset(self::PRESETS[$key]);
    }

    /**
     * @return array{id: string, label: string, description: string, tokens: array<string, string>}
     */
    public static function get(?string $preset): array
    {
        return self::PRESETS[self::normalize($preset)];
    }

    /**
     * @return list<string>
     */
    public static function ids(): array
    {
        return array_keys(self::PRESETS);
    }

    /**
     * Sanitize optional CSS custom property overrides against the base allow-list.
     *
     * @param array<mixed> $tokens
     * @return array<string, string>
     */
    public static function sanitizeTokenOverrides(array $tokens): array
    {
        $allowed = self::PRESETS[self::DEFAULT_PRESET]['tokens'];
        $clean = [];
        foreach ($tokens as $name => $value) {
            if (!is_string($name) || !isset($allowed[$name]) || !is_string($value)) {
                continue;
            }
            $val = trim($value);
            if ($val === '' || strlen($val) > 120 || preg_match('/[;{}<>\\\\\x00-\x1f\x7f]/', $val)) {
                continue;
            }
            if (in_array($name, ['--blog-serif', '--blog-sans'], true)) {
                if (!preg_match('/^[a-zA-Z0-9,\s"\'-]+$/', $val)) {
                    continue;
                }
            } elseif (!preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/D', $val)) {
                continue;
            }
            $clean[$name] = $val;
        }
        return $clean;
    }
}
