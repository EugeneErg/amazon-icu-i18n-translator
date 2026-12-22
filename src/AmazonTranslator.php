<?php

declare(strict_types=1);

namespace EugeneErg\AmazonIcuI18nTranslator;

use EugeneErg\AmazonIcuI18nTranslator\Client\AmazonClient;
use EugeneErg\AmazonIcuI18nTranslator\Client\TranslateRequest;
use EugeneErg\HttpProviderIcuI18nTranslator\Batch\Answer;
use EugeneErg\HttpProviderIcuI18nTranslator\Batch\Chunks;
use EugeneErg\HttpProviderIcuI18nTranslator\Batch\Requests;
use EugeneErg\HttpProviderIcuI18nTranslator\Cache\CachedValue;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\ProviderExceptionInterface;
use EugeneErg\HttpProviderIcuI18nTranslator\Languages\LocaleMatcher;
use EugeneErg\HttpProviderIcuI18nTranslator\Markup\HtmlPlaceholders;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use Psr\SimpleCache\CacheInterface;
use Psr\SimpleCache\InvalidArgumentException;

use function mb_strlen;

/**
 * Amazon Translate as a provider of eugene-erg/icu-i18n-translator.
 *
 * Variables travel as HTML Amazon leaves untranslated. Amazon takes no context, and one text per request
 * (at most 10,000 bytes): the texts of a file are sent one by one. Texts without words are not sent.
 */
final readonly class AmazonTranslator implements TranslatorInterface
{
    private Requests $requests;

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
        // one text per request
        $this->requests = new Requests(new HtmlPlaceholders(), new Chunks(1, 1), mb_strlen(...));
        $this->languages = new CachedValue(Languages::class, $cacheKey, $cache, $cacheTtl);
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     * @throws UnexpectedTranslateDirectionException
     */
    public function translate(TranslationRequest $request): TranslationResult
    {
        $languages = $this->languages();
        $source = $request->fromLocale === null ? null : $languages->code($request->fromLocale);
        $target = $languages->code($request->toLocale);

        if ($target === null || ($source === null && $request->fromLocale !== null)) {
            throw new UnexpectedTranslateDirectionException('Amazon Translate does not translate ' . ($request->fromLocale === null ? '' : $request->fromLocale . ' ') . 'into ' . $request->toLocale . '.');
        }

        return $this->requests->translate($request, fn (array $texts): array => array_map(function (string $text) use ($source, $target): Answer {
            $translation = $this->client->translate($this->request($text, $target, $source));

            return new Answer($translation->text, $translation->sourceLanguage === '' ? null : LocaleMatcher::locale($translation->sourceLanguage));
        }, $texts));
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
     * @param string $text HTML
     */
    private function request(string $text, string $target, string|null $source): TranslateRequest
    {
        return new TranslateRequest($text, $target, $source, $this->formality, $this->maskProfanity, $this->brevity, $this->terminologies);
    }
}
