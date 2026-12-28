<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Supported BYOK LLM providers for the Editorial AI Studio.
 */
class AiProvider implements OptionSourceInterface
{
    public const OPENAI = 'openai';
    public const ANTHROPIC = 'anthropic';
    public const GEMINI = 'gemini';
    public const OPENAI_COMPATIBLE = 'openai_compatible';

    public function toOptionArray(): array
    {
        return [
            ['value' => self::OPENAI, 'label' => __('OpenAI (Responses API)')],
            ['value' => self::ANTHROPIC, 'label' => __('Anthropic Claude (Messages API)')],
            ['value' => self::GEMINI, 'label' => __('Google Gemini (GenerateContent API)')],
            ['value' => self::OPENAI_COMPATIBLE, 'label' => __('OpenAI-Compatible (Custom HTTPS Endpoint)')],
        ];
    }

    /**
     * @return list<string>
     */
    public static function allowed(): array
    {
        return [
            self::OPENAI,
            self::ANTHROPIC,
            self::GEMINI,
            self::OPENAI_COMPATIBLE,
        ];
    }
}
