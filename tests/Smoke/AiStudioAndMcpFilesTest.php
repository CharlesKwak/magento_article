<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class AiStudioAndMcpFilesTest extends TestCase
{
    private function moduleRoot(): string
    {
        return dirname(__DIR__, 2) . '/app/code/ThirdParty/BlogArticle';
    }

    public function testStudioAndMcpModuleFilesExist(): void
    {
        $root = $this->moduleRoot();
        $required = [
            '/Model/Source/AiProvider.php',
            '/Model/Editorial/Settings.php',
            '/Model/Editorial/Provider/EndpointGuard.php',
            '/Model/Editorial/Provider/LlmProviderInterface.php',
            '/Model/Editorial/Provider/ProviderRegistry.php',
            '/Model/Editorial/Provider/OpenAiProvider.php',
            '/Model/Editorial/Provider/AnthropicProvider.php',
            '/Model/Editorial/Provider/GeminiProvider.php',
            '/Model/Editorial/Provider/OpenAiCompatibleProvider.php',
            '/Model/Editorial/Studio/DesignPresets.php',
            '/Model/Editorial/Studio/WireframeCompiler.php',
            '/Model/Editorial/Studio/WireframeParser.php',
            '/Model/Editorial/Studio/StateRepository.php',
            '/Model/Editorial/Studio/ContextBuilder.php',
            '/Model/Editorial/Studio/StudioOrchestrator.php',
            '/Model/Editorial/Agent/AgentInterface.php',
            '/Model/Editorial/Agent/AgentRegistry.php',
            '/Model/Editorial/Agent/StrategistAgent.php',
            '/Model/Editorial/Agent/MerchandiserAgent.php',
            '/Model/Editorial/Agent/CopywriterAgent.php',
            '/Model/Editorial/Agent/DesignerAgent.php',
            '/Model/Mcp/Protocol.php',
            '/Model/Mcp/Settings.php',
            '/Model/Mcp/ExternalServerRegistry.php',
            '/Model/Mcp/Client.php',
            '/Model/Mcp/Server.php',
            '/Setup/Patch/Schema/AddStudioState.php',
            '/Console/Command/AiConfigureCommand.php',
            '/Console/Command/McpServeCommand.php',
            '/Controller/Adminhtml/Studio/Configure.php',
            '/Controller/Adminhtml/Studio/RunAgent.php',
            '/Controller/Adminhtml/Studio/Preview.php',
            '/Controller/Adminhtml/Studio/Mcp.php',
            '/Controller/Mcp/Endpoint.php',
            '/Block/Adminhtml/Studio.php',
            '/view/adminhtml/templates/studio/workspace.phtml',
            '/view/adminhtml/web/css/studio.css',
            '/view/adminhtml/web/js/studio/studio-core.js',
            '/view/adminhtml/web/js/studio/studio-app.js',
            '/view/frontend/web/css/blogarticle-presets.css',
        ];
        foreach ($required as $rel) {
            self::assertFileExists($root . $rel, 'Missing expected file: ' . $rel);
        }
    }

    public function testXmlAndSecurityConfigurationWiring(): void
    {
        $root = $this->moduleRoot();

        $system = file_get_contents($root . '/etc/adminhtml/system.xml');
        self::assertStringContainsString('id="assistant"', $system);
        self::assertStringContainsString('id="provider"', $system);
        self::assertStringContainsString('id="custom_endpoint"', $system);
        self::assertStringContainsString('id="api_key"', $system);
        self::assertStringContainsString('id="mcp"', $system);
        self::assertStringContainsString('id="server_enabled"', $system);
        self::assertStringContainsString('id="server_token"', $system);
        self::assertStringContainsString('id="external_servers"', $system);
        self::assertStringContainsString('Magento\\Config\\Model\\Config\\Backend\\Encrypted', $system);

        $config = file_get_contents($root . '/etc/config.xml');
        self::assertStringContainsString('<studio_enabled>1</studio_enabled>', $config);
        self::assertStringContainsString('<enabled>0</enabled>', $config);
        self::assertStringContainsString('<server_enabled>0</server_enabled>', $config);
        self::assertStringContainsString('<allow_draft_writes>0</allow_draft_writes>', $config);
        self::assertStringContainsString('<client_enabled>0</client_enabled>', $config);

        $di = file_get_contents($root . '/etc/di.xml');
        self::assertStringContainsString('blogarticle/assistant/api_key', $di);
        self::assertStringContainsString('blogarticle/mcp/server_token', $di);
        self::assertStringContainsString('blogarticle/mcp/external_servers', $di);
        self::assertStringContainsString('AiConfigureCommand\\Proxy', $di);
        self::assertStringContainsString('McpServeCommand\\Proxy', $di);
        self::assertStringContainsString('ProviderRegistry', $di);
        self::assertStringContainsString('AgentRegistry', $di);

        $acl = file_get_contents($root . '/etc/acl.xml');
        self::assertStringContainsString('ThirdParty_BlogArticle::mcp', $acl);

        $schema = file_get_contents($root . '/etc/db_schema.xml');
        self::assertStringContainsString('thirdparty_blogarticle_studio_state', $schema);

        $whitelist = json_decode(file_get_contents($root . '/etc/db_schema_whitelist.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('thirdparty_blogarticle_studio_state', $whitelist);

        $editLayout = file_get_contents($root . '/view/adminhtml/layout/blogarticle_post_edit.xml');
        self::assertStringContainsString('ThirdParty\\BlogArticle\\Block\\Adminhtml\\Studio', $editLayout);
        self::assertStringContainsString('ThirdParty_BlogArticle::css/studio.css', $editLayout);
        self::assertStringContainsString('blogarticle.post.edit', $editLayout);
        self::assertStringContainsString('blogarticle.assistant', $editLayout);

        $postLayout = file_get_contents($root . '/view/frontend/layout/blog_post_view.xml');
        self::assertStringContainsString('ThirdParty_BlogArticle::css/blogarticle-presets.css', $postLayout);
    }

    public function testRebrandedRepositoryAndDocsExistWithoutPersonalName(): void
    {
        $repoRoot = dirname(__DIR__, 2);
        self::assertFileExists($repoRoot . '/docs/AI_STUDIO.md');
        self::assertFileExists($repoRoot . '/docs/MCP_INTEGRATION.md');

        $composer = json_decode(file_get_contents($repoRoot . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('https://github.com/forma-editorial/magento-editorial-studio', $composer['homepage']);
        self::assertStringNotContainsString('CharlesKwak', json_encode($composer));
        self::assertStringNotContainsString('Charles Kwak', json_encode($composer));
    }
}
