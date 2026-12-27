<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class BlogEnhancementsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../app/code/ThirdParty/BlogArticle/';

    public function testSuggestionSwitchAndBothEntryPoints(): void
    {
        $config = simplexml_load_file(self::ROOT . 'etc/config.xml');
        $this->assertSame('1', (string) $config->default->blogarticle->list->autocomplete_enabled);
        $system = simplexml_load_file(self::ROOT . 'etc/adminhtml/system.xml');
        $this->assertCount(1, $system->xpath('//group[@id="list"]/field[@id="autocomplete_enabled"]'));
        $controller = file_get_contents(self::ROOT . 'Controller/Search/Suggest.php');
        $this->assertStringContainsString('HttpGetActionInterface', $controller);
        $this->assertStringContainsString("'no-store'", $controller);
        foreach (['article.phtml', 'sidebar/search.phtml'] as $name) {
            $html = file_get_contents(self::ROOT . 'view/frontend/templates/' . $name);
            $this->assertStringContainsString('isAutocompleteEnabled()', $html);
            $this->assertStringContainsString('ThirdParty_BlogArticle/js/search-suggest', $html);
            $this->assertStringContainsString('blog/search/suggest', $html);
        }
        foreach (['en_US', 'ko_KR'] as $locale) {
            $csv = file_get_contents(self::ROOT . 'i18n/' . $locale . '.csv');
            foreach (['Search suggestions', 'No matching titles', 'Save as Draft'] as $label) {
                $this->assertStringContainsString('"' . $label . '",', $csv);
            }
        }
    }

    public function testAdminDraftAndDateChecksPrecedeSave(): void
    {
        $form = file_get_contents(self::ROOT . 'view/adminhtml/templates/post/edit.phtml');
        $this->assertStringContainsString('name="save_as_draft"', $form);
        $this->assertStringContainsString('type="datetime-local"', $form);
        $this->assertStringContainsString('ThirdParty_BlogArticle/js/post-editor', $form);
        $save = file_get_contents(self::ROOT . 'Controller/Adminhtml/Post/Save.php');
        $this->assertStringContainsString('HttpPostActionInterface', $save);
        $this->assertStringContainsString('ThirdParty_BlogArticle::posts', $save);
        $this->assertStringContainsString('$saveDraft && $postId && $post->getIsActive()', $save);
        $this->assertStringContainsString("\$data['is_active'] = 0;", $save);
        $this->assertMatchesRegularExpression(
            '/if \(\$saveDraft && \$postId && \$post->getIsActive\(\)\) \{[^}]+dataPersistor->set\(/',
            $save
        );
        $this->assertStringContainsString('PublicationDate::normalize', $save);
        $this->assertLessThan(strpos($save, '$post->save()'), strpos($save, 'PublicationDate::normalize'));
    }
}
