<?php

declare(strict_types=1);

namespace EugeneErg\AmazonIcuI18nTranslator\Client;

use EugeneErg\AmazonIcuI18nTranslator\Formality;

/**
 * One call of TranslateText: one text of at most 10,000 bytes.
 */
final readonly class TranslateRequest
{
    /**
     * @param string|null $sourceLanguage null to detect
     * @param list<string> $terminologies names of custom terminologies
     */
    public function __construct(
        public string $text,
        public string $targetLanguage,
        public string|null $sourceLanguage = null,
        public Formality|null $formality = null,
        public bool $maskProfanity = false,
        public bool $brevity = false,
        public array $terminologies = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function body(): array
    {
        $body = ['Text' => $this->text, 'SourceLanguageCode' => $this->sourceLanguage ?? 'auto', 'TargetLanguageCode' => $this->targetLanguage];
        $settings = [];

        if ($this->formality !== null) {
            $settings['Formality'] = $this->formality->value;
        }

        if ($this->maskProfanity) {
            $settings['Profanity'] = 'MASK';
        }

        if ($this->brevity) {
            $settings['Brevity'] = 'ON';
        }

        if ($settings !== []) {
            $body['Settings'] = $settings;
        }

        if ($this->terminologies !== []) {
            $body['TerminologyNames'] = $this->terminologies;
        }

        return $body;
    }
}
