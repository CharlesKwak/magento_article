<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial\Provider;

/**
 * DI-extensible registry of BYOK LLM providers.
 */
class ProviderRegistry
{
    /** @var array<string, LlmProviderInterface> */
    private array $providers = [];

    /**
     * @param array<int|string, LlmProviderInterface> $providers Optional extra or override providers via DI.
     */
    public function __construct(
        OpenAiProvider $openAi,
        AnthropicProvider $anthropic,
        GeminiProvider $gemini,
        OpenAiCompatibleProvider $openAiCompatible,
        array $providers = []
    ) {
        foreach ([$openAi, $anthropic, $gemini, $openAiCompatible] as $builtin) {
            $this->providers[$builtin->id()] = $builtin;
        }
        foreach ($providers as $provider) {
            if ($provider instanceof LlmProviderInterface) {
                $this->providers[$provider->id()] = $provider;
            }
        }
    }

    public function get(string $id): LlmProviderInterface
    {
        $key = strtolower(trim($id));
        if (!isset($this->providers[$key])) {
            throw new \InvalidArgumentException('Unsupported AI provider.');
        }
        return $this->providers[$key];
    }

    public function has(string $id): bool
    {
        return isset($this->providers[strtolower(trim($id))]);
    }

    /**
     * @return array<string, LlmProviderInterface>
     */
    public function all(): array
    {
        return $this->providers;
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_keys($this->providers);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function options(): array
    {
        $list = [];
        foreach ($this->providers as $provider) {
            $list[] = ['value' => $provider->id(), 'label' => $provider->label()];
        }
        return $list;
    }
}
