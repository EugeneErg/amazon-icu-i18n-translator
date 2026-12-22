<?php

declare(strict_types=1);

namespace Tests;

use DateTimeImmutable;
use EugeneErg\AmazonIcuI18nTranslator\AmazonTranslator;
use EugeneErg\AmazonIcuI18nTranslator\Auth\Credentials;
use EugeneErg\AmazonIcuI18nTranslator\Auth\StaticCredentials;
use EugeneErg\AmazonIcuI18nTranslator\Client\AmazonClient;
use EugeneErg\AmazonIcuI18nTranslator\Formality;
use EugeneErg\AmazonIcuI18nTranslator\Languages;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceText;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\AmazonEcho;
use Tests\Support\ArrayCache;
use Tests\Support\FakeHttp;

use function str_replace;

/**
 * @internal
 */
final class AmazonTranslatorTest extends TestCase
{
    private static function withLanguages(): FakeHttp
    {
        return (new FakeHttp())->json(['Languages' => [['LanguageCode' => 'en'], ['LanguageCode' => 'de'], ['LanguageCode' => 'zh-TW']]]);
    }

    /**
     * @param list<string> $terminologies
     */
    private static function translator(FakeHttp $http, Formality|null $formality = null, array $terminologies = [], ArrayCache|null $cache = null): AmazonTranslator
    {
        $factory = new Psr17Factory();
        $client = new AmazonClient(
            new HttpJsonClient($http, $factory, $factory),
            new StaticCredentials(new Credentials('AKID', 'secret')),
            'eu-central-1',
            now: static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-03T10:00:00Z'),
        );

        return new AmazonTranslator($client, $formality, terminologies: $terminologies, cache: $cache, cacheTtl: 3600);
    }

    /**
     * @param list<list<string|Variable>> $patterns
     */
    private static function request(array $patterns, string|null $fromLocale, string $toLocale, string|null $context = null): TranslationRequest
    {
        return new TranslationRequest(array_map(static fn (array $pattern): SourceText => new SourceText($pattern, $context), $patterns), $toLocale, $fromLocale);
    }

    /**
     * @return array<int, list<string|Variable>>
     */
    private static function patterns(TranslationResult $result): array
    {
        return array_map(static fn (Translated $translated): array => $translated->pattern, $result->translated);
    }

    #[Test]
    public function variablesSurviveTheTrip(): void
    {
        $http = self::withLanguages()->reply(AmazonEcho::of(static fn (string $text): string => str_replace(['Hello', 'friends'], ['Hallo', 'Freunde'], $text)));

        $translated = self::translator($http, Formality::Informal, ['brands'])->translate(self::request([['Hello ', new Variable(0), ' & friends']], 'en_US', 'de_AT'));

        $this->assertEquals([['Hallo ', new Variable(0), ' & Freunde']], self::patterns($translated));
        $this->assertSame([
            'Text' => 'Hello <span translate="no">0</span> &amp; friends',
            'SourceLanguageCode' => 'en',
            'TargetLanguageCode' => 'de',
            'Settings' => ['Formality' => 'INFORMAL'],
            'TerminologyNames' => ['brands'],
        ], $http->body(1));
    }

    #[Test]
    public function aTextWithoutWordsIsNotSent(): void
    {
        $http = self::withLanguages();

        $this->assertEquals([[new Variable(0), ' – 5']], self::patterns(self::translator($http)->translate(self::request([[new Variable(0), ' – 5']], 'en', 'de'))));
        $this->assertCount(1, $http->requests);
    }

    #[Test]
    public function theSourceLanguageCanBeDetected(): void
    {
        $http = self::withLanguages()->reply(AmazonEcho::of(static fn (string $text): string => 'Hallo', 'zh-TW'))->json(['TranslatedText' => 'Hallo']);
        $translator = self::translator($http);

        $first = $translator->translate(self::request([['你好']], null, 'de'))->translated[0];
        $second = $translator->translate(self::request([['Hello']], null, 'de'))->translated[0];

        $this->assertSame(['zh_TW', ['Hallo']], [$first->locale, $first->pattern]);
        $this->assertNull($second->locale);
        $this->assertSame('auto', $http->body(1)['SourceLanguageCode']);
    }

    #[Test]
    public function theDirectionsComeFromTheLanguagesOfAmazon(): void
    {
        $translator = self::translator(self::withLanguages());

        $this->assertTrue($translator->canTranslate('de', 'en'));
        $this->assertTrue($translator->canTranslate('zh_Hant'));
        $this->assertFalse($translator->canTranslate('tlh'));
        $this->assertFalse($translator->canTranslate('de', 'tlh'));
    }

    #[Test]
    public function anUnknownDirectionIsRefused(): void
    {
        $this->expectException(UnexpectedTranslateDirectionException::class);

        self::translator(self::withLanguages())->translate(self::request([['Hi']], 'tlh', 'de'));
    }

    #[Test]
    public function anUnknownTargetIsRefusedWhenDetecting(): void
    {
        $this->expectException(UnexpectedTranslateDirectionException::class);

        self::translator(self::withLanguages())->translate(self::request([['Hi']], null, 'tlh'));
    }

    #[Test]
    public function theLanguagesAreAskedOnceAndCached(): void
    {
        $cache = new ArrayCache();
        $http = self::withLanguages();

        self::translator($http, cache: $cache)->canTranslate('de');
        self::translator($http, cache: $cache)->canTranslate('de');
        $translator = self::translator($http, cache: $cache);

        $this->assertSame($translator->languages(), $translator->languages());
        $this->assertCount(1, $http->requests);
        $this->assertInstanceOf(Languages::class, $cache->values['amazon-icu-i18n-translator.languages']);
        $this->assertSame(3600, $cache->ttls['amazon-icu-i18n-translator.languages']);
    }
}
