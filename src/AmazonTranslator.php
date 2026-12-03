<?php

declare(strict_types=1);

namespace EugeneErg\AmazonIcuI18nTranslator;

use EugeneErg\AmazonIcuI18nTranslator\Client\AmazonClient;
use EugeneErg\AmazonIcuI18nTranslator\Client\TranslateRequest;
use EugeneErg\AmazonIcuI18nTranslator\Exceptions\AmazonExceptionInterface;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use Psr\SimpleCache\CacheInterface;
use Psr\SimpleCache\InvalidArgumentException;

use function array_values;

/**
 * Amazon Translate as a provider of eugene-erg/icu-i18n-translator.
 *
 * Variables travel as HTML Amazon leaves untranslated. Amazon takes no context, and one text per request
 * (at most 10,000 bytes): the texts of a file are sent one by one. Texts without words are not sent.
 */
final class AmazonTranslator implements TranslatorInterface
{
    private Languages|null $languages = null;

    /**
     * @param list<string> $terminologies names of custom terminologies applied to every text
     * @param int<1, max> $cacheTtl seconds the languages are kept in the cache
     */
    public function __construct(
        private readonly AmazonClient $client,
        private readonly Formality|null $formality = null,
        private readonly bool $maskProfanity = false,
        private readonly bool $brevity = false,
        private readonly array $terminologies = [],
        private readonly CacheInterface|null $cache = null,
        private readonly int $cacheTtl = 86_400,
        private readonly string $cacheKey = 'amazon-icu-i18n-translator.languages',
    ) {
    }

    /**
     * @throws AmazonExceptionInterface
     * @throws InvalidArgumentException
     * @throws UnexpectedTranslateDirectionException
     */
    public function translate(array $pattern, string $fromLocale, string $toLocale, string|null $context = null): array
    {
        $languages = $this->languages();
        $source = $languages->code($fromLocale);
        $target = $languages->code($toLocale);

        if ($source === null || $target === null) {
            throw new UnexpectedTranslateDirectionException("Amazon Translate does not translate {$fromLocale} into {$toLocale}.");
        }

        if (!HtmlPattern::hasWords($pattern)) {
            return array_values($pattern);
        }

        return HtmlPattern::decode($this->client->translate($this->request($pattern, $target, $source))->text, $pattern);
    }

    /**
     * @throws AmazonExceptionInterface
     * @throws InvalidArgumentException
     * @throws UnexpectedTranslateDirectionException
     */
    public function translateWithDetect(array $pattern, string $toLocale, string|null $context = null): Translated
    {
        $target = $this->languages()->code($toLocale) ?? throw new UnexpectedTranslateDirectionException("Amazon Translate does not translate into {$toLocale}.");
        $translation = $this->client->translate($this->request($pattern, $target, null));

        return new Translated(
            $translation->sourceLanguage === '' ? '' : Languages::locale($translation->sourceLanguage),
            HtmlPattern::decode($translation->text, $pattern),
        );
    }

    /**
     * @throws AmazonExceptionInterface
     * @throws InvalidArgumentException
     */
    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
    {
        $languages = $this->languages();

        return $languages->code($toLocale) !== null && ($fromLocale === null || $languages->code($fromLocale) !== null);
    }

    /**
     * @throws AmazonExceptionInterface
     * @throws InvalidArgumentException
     */
    public function languages(): Languages
    {
        if ($this->languages !== null) {
            return $this->languages;
        }

        $cached = $this->cache?->get($this->cacheKey);

        if (!$cached instanceof Languages) {
            $cached = new Languages($this->client->languages());
            $this->cache?->set($this->cacheKey, $cached, $this->cacheTtl);
        }

        return $this->languages = $cached;
    }

    /**
     * @param array<string|Variable> $pattern
     */
    private function request(array $pattern, string $target, string|null $source): TranslateRequest
    {
        return new TranslateRequest(HtmlPattern::encode($pattern), $target, $source, $this->formality, $this->maskProfanity, $this->brevity, $this->terminologies);
    }
}
