<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Adminhtml\Studio;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\Discovery\ArticleText;
use ThirdParty\BlogArticle\Model\Editorial\Studio\DesignPresets;
use ThirdParty\BlogArticle\Model\Editorial\Studio\WireframeCompiler;
use ThirdParty\BlogArticle\Model\Editorial\Studio\WireframeParser;
use ThirdParty\BlogArticle\Model\Health\CatalogSnapshot;
use ThirdParty\BlogArticle\Model\PostProductLink;

/**
 * Admin AJAX endpoint that compiles Studio wireframe/HTML into a safe Forma live preview snippet.
 */
class Preview extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'ThirdParty_BlogArticle::posts';

    public function __construct(
        Action\Context $context,
        private JsonFactory $jsonFactory,
        private WireframeCompiler $compiler,
        private WireframeParser $parser,
        private PostProductLink $links,
        private CatalogSnapshot $catalog,
        private StoreManagerInterface $stores
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $result = $this->jsonFactory->create()->setHeader('Cache-Control', 'no-store', true);

        try {
            $post = (array) $this->getRequest()->getPostValue();
            $title = is_string($post['title'] ?? null) ? ArticleText::plainText($post['title'], 255) : '';
            $excerpt = is_string($post['excerpt'] ?? null) ? ArticleText::plainText($post['excerpt'], 600) : '';
            $author = is_string($post['author'] ?? null) ? ArticleText::plainText($post['author'], 255) : '';
            $presetId = DesignPresets::normalize(
                is_string($post['design_preset'] ?? null) ? $post['design_preset'] : null
            );
            $preset = DesignPresets::get($presetId);
            $tokenOverrides = DesignPresets::sanitizeTokenOverrides($this->decodeArray($post['design_tokens'] ?? null));
            $tokens = array_merge($preset['tokens'], $tokenOverrides);

            $wireframe = $this->decodeArray($post['wireframe'] ?? null);
            $rawHtml = is_string($post['html'] ?? null)
                ? $post['html']
                : (is_string($post['content'] ?? null) ? $post['content'] : '');

            if ($wireframe !== []) {
                $compiledHtml = $this->compiler->compile($wireframe);
            } elseif (trim($rawHtml) !== '') {
                $parsed = $this->parser->parseHtml($rawHtml, $title);
                $compiledHtml = $this->compiler->compile($parsed['wireframe']);
            } else {
                $compiledHtml = '';
            }

            [$bodyWithAnchors, $toc] = $this->injectHeadingIdsAndBuildToc($compiledHtml);

            $warnings = [];
            $products = $this->loadPreviewProducts($post, $warnings);
            $productCardsHtml = $this->renderProductCards($products);

            $placedInline = false;
            $renderedBody = (string) preg_replace_callback(
                '~<p>\s*\[blog-products\]\s*</p>~i',
                static function () use (&$placedInline, $productCardsHtml): string {
                    if ($placedInline) {
                        return '';
                    }
                    $placedInline = true;
                    return $productCardsHtml !== ''
                        ? $productCardsHtml
                        : '<div class="blog-studio-slot-placeholder">Product cards will render here when SKUs are linked.</div>';
                },
                $bodyWithAnchors
            );
            if (!$placedInline && $productCardsHtml !== '') {
                $renderedBody .= "\n" . $productCardsHtml;
            }

            $previewHtml = $this->buildFormaPreview(
                $presetId,
                $tokens,
                $title,
                $author,
                $excerpt,
                $toc,
                $renderedBody
            );

            return $result->setData([
                'ok' => true,
                'compiled_html' => $compiledHtml,
                'preview_html' => $previewHtml,
                'design_preset' => $presetId,
                'toc' => $toc,
                'products' => $products,
                'warnings' => $warnings,
            ]);
        } catch (\InvalidArgumentException|LocalizedException $error) {
            $result->setHttpResponseCode(422);
            return $result->setData([
                'ok' => false,
                'error' => $error->getMessage(),
            ]);
        } catch (\Throwable) {
            $result->setHttpResponseCode(500);
            return $result->setData([
                'ok' => false,
                'error' => 'Could not render Studio preview.',
            ]);
        }
    }

    /**
     * @param array<string, mixed> $post
     * @param list<string> $warnings
     * @return list<array<string, mixed>>
     */
    private function loadPreviewProducts(array $post, array &$warnings): array
    {
        $rawRefs = $post['product_skus'] ?? '';
        if (is_array($rawRefs)) {
            $tokens = array_values(array_filter(array_map(
                static fn ($v) => is_string($v) ? trim($v) : '',
                $rawRefs
            )));
            $refString = implode(',', $tokens);
        } elseif (is_string($rawRefs)) {
            $refString = trim($rawRefs);
            $tokens = $refString === '' ? [] : (preg_split('/[\s,;]+/', $refString, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        } else {
            return [];
        }

        if ($tokens === []) {
            return [];
        }
        if (count($tokens) > 8) {
            $warnings[] = 'Preview is limited to the first 8 linked products.';
            $refString = implode(',', array_slice($tokens, 0, 8));
        }

        $storeId = filter_var($post['store_id'] ?? null, FILTER_VALIDATE_INT);
        if ($storeId === false || $storeId < 1) {
            try {
                $defaultStore = $this->stores->getDefaultStoreView();
                $storeId = $defaultStore ? (int) $defaultStore->getId() : 0;
            } catch (\Throwable) {
                $storeId = 0;
            }
        }
        if ($storeId < 1) {
            $warnings[] = 'Select an active store view to preview live catalog product cards.';
            return [];
        }

        try {
            $ids = $this->links->resolveProductIds($refString);
            if ($ids === []) {
                return [];
            }
            return array_values($this->catalog->load($ids, $storeId));
        } catch (\Throwable $e) {
            $warnings[] = $e instanceof LocalizedException ? $e->getMessage() : 'Could not load linked catalog products for preview.';
            return [];
        }
    }

    /**
     * @param array<string, string> $tokens
     * @param list<array{id: string, level: int, text: string}> $toc
     */
    private function buildFormaPreview(
        string $presetId,
        array $tokens,
        string $title,
        string $author,
        string $excerpt,
        array $toc,
        string $bodyHtml
    ): string {
        $styleParts = [];
        foreach ($tokens as $name => $value) {
            $styleParts[] = $this->esc($name) . ':' . $this->esc($value);
        }
        $styleAttr = implode(';', $styleParts);

        $html = '<article class="blogarticle-ui blogarticle-studio-preview" data-blog-preset="'
            . $this->esc($presetId) . '" style="' . $styleAttr . '">';

        $html .= '<header class="blog-studio-preview-header">';
        if ($title !== '') {
            $html .= '<h1>' . $this->esc($title) . '</h1>';
        }
        if ($author !== '') {
            $html .= '<p class="blog-studio-preview-author">' . $this->esc($author) . '</p>';
        }
        if ($excerpt !== '') {
            $html .= '<p class="blog-studio-preview-excerpt">' . $this->esc($excerpt) . '</p>';
        }
        $html .= '</header>';

        if (count($toc) >= 2) {
            $html .= '<nav class="blog-studio-preview-toc" aria-label="Table of contents"><ul>';
            foreach ($toc as $item) {
                $html .= '<li class="toc-level-' . (int) $item['level'] . '">'
                    . '<a href="#' . $this->esc($item['id']) . '">' . $this->esc($item['text']) . '</a>'
                    . '</li>';
            }
            $html .= '</ul></nav>';
        }

        $html .= '<div class="blog-studio-preview-body">' . $bodyHtml . '</div>';
        $html .= '</article>';
        return $html;
    }

    /**
     * @param list<array<string, mixed>> $products
     */
    private function renderProductCards(array $products): string
    {
        if ($products === []) {
            return '';
        }
        $cards = [];
        foreach ($products as $product) {
            $name = $this->esc((string) ($product['name'] ?? ('Product #' . (int) ($product['id'] ?? 0))));
            $sku = $this->esc((string) ($product['sku'] ?? ''));
            $priceText = '';
            if (isset($product['price'], $product['currency']) && is_numeric($product['price'])) {
                $priceText = '<p class="blog-studio-card-price">'
                    . $this->esc((string) $product['currency'] . ' ' . number_format((float) $product['price'], 2))
                    . '</p>';
            }
            $badge = '';
            if (isset($product['problem']) && is_string($product['problem']) && $product['problem'] !== '') {
                $badge = '<p class="blog-studio-card-warning">Catalog status: ' . $this->esc($product['problem']) . '</p>';
            }
            $cards[] = '<div class="blog-studio-product-card">'
                . '<p class="blog-studio-card-title"><strong>' . $name . '</strong></p>'
                . ($sku !== '' ? '<p class="blog-studio-card-sku">SKU: ' . $sku . '</p>' : '')
                . $priceText
                . $badge
                . '</div>';
        }
        return '<section class="blog-studio-products" aria-label="Linked products">' . implode('', $cards) . '</section>';
    }

    /**
     * @return array{0: string, 1: list<array{id: string, level: int, text: string}>}
     */
    private function injectHeadingIdsAndBuildToc(string $html): array
    {
        if ($html === '') {
            return ['', []];
        }
        $used = [];
        $items = [];
        $updated = (string) preg_replace_callback(
            '/<(h([2-4]))>(.*?)<\/\1>/is',
            function (array $m) use (&$used, &$items): string {
                $tag = strtolower($m[1]);
                $level = (int) $m[2];
                $inner = $m[3];
                $text = trim(html_entity_decode(strip_tags($inner), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($text === '') {
                    return $m[0];
                }
                $base = strtolower(trim((string) preg_replace('/[^\p{L}\p{N}]+/u', '-', $text), '-'));
                if ($base === '') {
                    $base = 'section';
                }
                $id = $base;
                $n = 2;
                while (isset($used[$id])) {
                    $id = $base . '-' . $n;
                    ++$n;
                }
                $used[$id] = true;
                $items[] = ['id' => $id, 'level' => $level, 'text' => $text];
                return '<' . $tag . ' id="' . $this->esc($id) . '">' . $inner . '</' . $tag . '>';
            },
            $html
        );
        return [$updated, $items];
    }

    /**
     * @return array<mixed>
     */
    private function decodeArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value) || trim($value) === '') {
            return [];
        }
        try {
            $decoded = json_decode($value, true, 64, JSON_THROW_ON_ERROR);
            return is_array($decoded) ? $decoded : [];
        } catch (\JsonException) {
            return [];
        }
    }

    private function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
