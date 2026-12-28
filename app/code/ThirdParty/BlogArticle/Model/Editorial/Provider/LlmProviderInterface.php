<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial\Provider;

interface LlmProviderInterface
{
    public function id(): string;

    public function label(): string;

    public function completeJson(LlmRequest $request, ProviderCredentials $creds): LlmResponse;

    public function testConnection(ProviderCredentials $creds): ConnectionTestResult;
}
