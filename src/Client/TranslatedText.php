<?php

declare(strict_types=1);

namespace EugeneErg\AmazonIcuI18nTranslator\Client;

final readonly class TranslatedText
{
    /**
     * @param string $sourceLanguage the code of the source, the detected one when none was given
     */
    public function __construct(
        public string $text,
        public string $sourceLanguage = '',
    ) {
    }
}
