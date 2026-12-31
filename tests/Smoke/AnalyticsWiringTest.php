<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class AnalyticsWiringTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../app/code/ThirdParty/BlogArticle/';

    public function testEditorialPrioritiesRespectReportPermissionsAndEscapeFindings(): void
    {
        $block = file_get_contents(self::ROOT . 'Block/Adminhtml/Insights.php');
        foreach (['ThirdParty_BlogArticle::analytics', 'ThirdParty_BlogArticle::health', 'Magento_Catalog::products'] as $acl) {
            self::assertStringContainsString("isAllowed('$acl')", $block);
        }
        self::assertStringContainsString('->forTrends($id, $rows)', $block);
        self::assertStringContainsString('if ($this->canReviewPriorities())', $block);
        $report = file_get_contents(self::ROOT . 'view/adminhtml/templates/analytics/report.phtml');
        self::assertStringContainsString('$insights->canReviewPriorities()', $report);
        self::assertStringContainsString('href="#blog-priority-title"', $report);
        $template = file_get_contents(self::ROOT . 'view/adminhtml/templates/analytics/insights.phtml');
        self::assertStringContainsString('id="blog-priority-title"', $template);
        self::assertStringContainsString('id="blog-editorial-priorities"', $template);
        self::assertStringContainsString('$block->escapeHtml($issue)', $template);
        self::assertStringContainsString('$parent->editLink(', $template);
        self::assertStringContainsString('ThirdParty_BlogArticle::posts',
            file_get_contents(self::ROOT . 'Block/Adminhtml/Analytics.php'));
    }

    public function testSchemaHasOnlyDailyAnonymousAggregates(): void
    {
        $table = 'thirdparty_blogarticle_analytics';
        $xml = simplexml_load_file(self::ROOT . 'etc/db_schema.xml');
        $tables = $xml->xpath("/schema/table[@name='$table']");
        self::assertCount(1, $tables);
        $columns = static fn ($items) => array_map(static fn ($item) => (string) $item['name'], $items);
        $primary = ['store_id', 'event_day', 'post_id', 'product_id'];
        self::assertSame($primary, $columns($tables[0]->xpath('constraint[@referenceId="PRIMARY"]/column')));
        $all = array_merge($primary, ['impressions', 'clicks', 'carts', 'orders']);
        self::assertSame($all, $columns($tables[0]->xpath('column')));
        $whitelist = json_decode(file_get_contents(self::ROOT . 'etc/db_schema_whitelist.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($all, array_keys($whitelist[$table]['column']));
        $patch = file_get_contents(self::ROOT . 'Setup/Patch/Schema/AddArticleAnalytics.php');
        foreach ($all as $name) {
            self::assertStringContainsString("addColumn('$name'", $patch);
        }
    }

    public function testAdminAndFrontendWiring(): void
    {
        $acl = simplexml_load_file(self::ROOT . 'etc/acl.xml');
        self::assertCount(1, $acl->xpath('//resource[@id="ThirdParty_BlogArticle::analytics"]'));
        $menu = simplexml_load_file(self::ROOT . 'etc/adminhtml/menu.xml');
        self::assertCount(1, $menu->xpath('//add[@resource="ThirdParty_BlogArticle::analytics" and @action="blogarticle/analytics/index"]'));
        $admin = file_get_contents(self::ROOT . 'Controller/Adminhtml/Analytics/Index.php');
        self::assertStringContainsString("ADMIN_RESOURCE = 'ThirdParty_BlogArticle::analytics'", $admin);
        $defaults = simplexml_load_file(self::ROOT . 'etc/config.xml')->default->blogarticle->analytics;
        self::assertSame('0', (string) $defaults->enabled);
        self::assertSame('0', (string) $defaults->datalayer_enabled);
        $post = simplexml_load_file(self::ROOT . 'view/frontend/layout/blog_post_view.xml');
        self::assertCount(1, $post->xpath('/page/update[@handle="blogarticle_analytics"]'));
        $handle = simplexml_load_file(self::ROOT . 'view/frontend/layout/blogarticle_analytics.xml');
        self::assertCount(1, $handle->xpath('//block[@ifconfig="blogarticle/analytics/enabled"]'));
        $events = simplexml_load_file(self::ROOT . 'etc/frontend/events.xml');
        foreach (['checkout_cart_add_product_complete', 'checkout_onepage_controller_success_action'] as $name) {
            self::assertCount(1, $events->xpath("/config/event[@name='$name']/observer"));
        }
    }
}
