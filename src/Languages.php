<?php

declare(strict_types=1);

namespace EugeneErg\AmazonIcuI18nTranslator;

use EugeneErg\HttpProviderIcuI18nTranslator\Languages\LocaleMatcher;

/**
 * The languages of Amazon Translate and the ICU locales they are for: a locale is the closest code Amazon has
 * ("fr_CA" → "fr-CA", "pt_PT" → "pt-PT", "pt_BR" → "pt", "zh_TW" → "zh-TW", "zh_CN" → "zh").
 */
final readonly class Languages
{
    private LocaleMatcher $matcher;

    /**
     * @param list<string> $codes
     */
    public function __construct(private array $codes)
    {
        $this->matcher = new LocaleMatcher();
    }

    /**
     * @return list<string>
     */
    public function all(): array
    {
        return $this->codes;
    }

    public function code(string $locale): string|null
    {
        return $this->matcher->match($locale, $this->codes);
    }
}
