<?php

declare(strict_types=1);

namespace EugeneErg\AmazonIcuI18nTranslator;

use EugeneErg\AmazonIcuI18nTranslator\Client\AmazonClient;
use EugeneErg\AmazonIcuI18nTranslator\Client\TranslateRequest;
use EugeneErg\HttpProviderIcuI18nTranslator\Cache\CachedValue;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\ProviderExceptionInterface;
use EugeneErg\HttpProviderIcuI18nTranslator\Languages\LocaleMatcher;
use EugeneErg\HttpProviderIcuI18nTranslator\Markup\HtmlPlaceholders;
use EugeneErg\HttpProviderIcuI18nTranslator\Markup\Words;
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
final readonly class AmazonTranslator implements TranslatorInterface
{
    private HtmlPlaceholders $markup;

    /**
     * @var CachedValue<Languages>
     */
    private CachedValue $languages;

    /**
     * @param list<string> $terminologies names of custom terminologies applied to every text
     * @param int<1, max> $cacheTtl seconds the languages are kept in the cache
     */
    public function __construct(
        private AmazonClient $client,
        private Formality|null $formality = null,
        private bool $maskProfanity = false,
        private bool $brevity = false,
        private array $terminologies = [],
        CacheInterface|null $cache = null,
        int $cacheTtl = 86_400,
        string $cacheKey = 'amazon-icu-i18n-translator.languages',
    ) {
        $this->markup = new HtmlPlaceholders();
        $this->languages = new CachedValue(Languages::class, $cacheKey, $cache, $cacheTtl);
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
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

        if (!Words::in($pattern)) {
            return array_values($pattern);
        }

        return $this->markup->decode($this->client->translate($this->request($pattern, $target, $source))->text, $pattern);
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     * @throws UnexpectedTranslateDirectionException
     */
    public function translateWithDetect(array $pattern, string $toLocale, string|null $context = null): Translated
    {
        $target = $this->languages()->code($toLocale) ?? throw new UnexpectedTranslateDirectionException("Amazon Translate does not translate into {$toLocale}.");
        $translation = $this->client->translate($this->request($pattern, $target, null));

        return new Translated(
            $translation->sourceLanguage === '' ? '' : LocaleMatcher::locale($translation->sourceLanguage),
            $this->markup->decode($translation->text, $pattern),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     */
    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
    {
        $languages = $this->languages();

        return $languages->code($toLocale) !== null && ($fromLocale === null || $languages->code($fromLocale) !== null);
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     */
    public function languages(): Languages
    {
        return $this->languages->get(fn (): Languages => new Languages($this->client->languages()));
    }

    /**
     * @param array<string|Variable> $pattern
     */
    private function request(array $pattern, string $target, string|null $source): TranslateRequest
    {
        return new TranslateRequest($this->markup->encode($pattern), $target, $source, $this->formality, $this->maskProfanity, $this->brevity, $this->terminologies);
    }
}
