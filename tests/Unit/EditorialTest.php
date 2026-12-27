<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use ThirdParty\BlogArticle\Model\Editorial\Brief;
use ThirdParty\BlogArticle\Model\Health\Inspection;

final class EditorialTest extends TestCase
{
    public function testArticleReviewFlagsEveryCatalogStateWithoutInventingPrices(): void
    {
        $report = new Inspection();
        $post = [
            'update_time' => '2024-02-01 00:00:00', 'meta_robots' => 'NOINDEX',
            'content' => '<p>USD 15.00</p>'
        ];
        $products = [];
        foreach (['missing', 'disabled', 'website', 'visibility', 'stock', 'unknown'] as $i => $problem) {
            $products[] = ['id' => 50 + $i, 'problem' => $problem];
        }
        $issues = $report->inspect($post, $products, 1743465600, true);
        self::assertCount(8, $issues);
        self::assertStringContainsString('age', $issues[0]);
        self::assertStringContainsString('restricted', $issues[1]);
        foreach ($products as $i => $item) {
            self::assertStringContainsString('#' . $item['id'], $issues[$i + 2]);
        }
        $post['meta_robots'] = null;
        $post['content'] = '<p>[blog-products]</p>';
        self::assertCount(1, $report->inspect($post, [], 0, true));
        self::assertCount(2, $report->inspect($post, [], 0, false));
    }

    public function testPriceReviewIsLimitedToOneLinkedProductAndOneExplicitCurrency(): void
    {
        $report = new Inspection();
        $post = ['update_time' => '2025-01-01 00:00:00', 'content' => '<p>정가 12,000원</p>'];
        $product = ['sku' => '00123', 'currency' => 'KRW', 'price' => 9900];
        $issues = $report->inspect($post, [$product], 0, true);
        self::assertCount(1, $issues);
        self::assertStringContainsString('12000 KRW', $issues[0]);
        self::assertSame([], $report->inspect($post, [$product, $product], 0, true));
        foreach (['₩9,900', '100 USD', '€47', '15,000원 and 20,000원', '2026', '<span hidden>15000원</span>'] as $text) {
            $post['content'] = $text;
            self::assertSame([], $report->inspect($post, [$product], 0, true), $text);
        }
        $post['content'] = 'USD 19.99';
        $product['currency'] = 'USD';
        $product['price'] = 19.95;
        self::assertCount(1, $report->inspect($post, [$product], 0, true));
    }

    public function testBriefKeepsInstructionsSeparateAndForwardsOnlySelectedTextAndFacts(): void
    {
        $brief = new Brief();
        foreach (['guide', 'summary', 'translate', 'review', 'links', 'products'] as $mode) {
            $input = $brief->input([
                'mode' => $mode, 'language' => 'Korean', 'source' => '<p>Test</p><script>secret</script>',
                'form_key' => 'not-sent', 'references' => 'sku:007'
            ]);
            $payload = $brief->payload('test-model', $input, [['sku' => '007']], []);
            self::assertFalse($payload['store']);
            self::assertStringContainsString('Korean', $payload['instructions']);
            self::assertSame(['text' => 'Test', 'products' => [['sku' => '007']], 'articles' => []],
                json_decode($payload['input'], true, 512, JSON_THROW_ON_ERROR));
        }
        $response = ['status' => 'completed', 'output' => [
            ['type' => 'reasoning', 'content' => [['type' => 'output_text', 'text' => 'private']]],
            ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'Useful draft.']]]
        ]];
        self::assertSame('Useful draft.', $brief->read($response));
    }

    public function testUnsupportedRequestsAndIncompleteOrRefusedResultsFailClosed(): void
    {
        $brief = new Brief();
        $valid = ['source' => 'Hi', 'mode' => 'summary', 'language' => 'Korean'];
        foreach ([
            ['source' => ''], ['source' => ['bad']], ['source' => str_repeat('한', 12001)],
            ['language' => 'Make changes'], ['mode' => 'publish'], ['references' => []]
        ] as $bad) {
            try {
                $brief->input($bad + $valid);
                self::fail('Invalid editorial input was accepted');
            } catch (InvalidArgumentException $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
        foreach ([[], ['status' => 'incomplete'], ['status' => 'completed', 'output' => [
            ['type' => 'message', 'content' => [['type' => 'refusal', 'refusal' => 'Stop']]]
        ]]] as $response) {
            try {
                $brief->read($response);
                self::fail('Missing text was accepted');
            } catch (RuntimeException $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
    }
}
