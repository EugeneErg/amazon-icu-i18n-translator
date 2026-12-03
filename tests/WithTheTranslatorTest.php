<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\AmazonIcuI18nTranslator\AmazonTranslator;
use EugeneErg\AmazonIcuI18nTranslator\Auth\Credentials;
use EugeneErg\AmazonIcuI18nTranslator\Auth\StaticCredentials;
use EugeneErg\AmazonIcuI18nTranslator\Client\AmazonClient;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\AmazonEcho;
use Tests\Support\FakeHttp;

use function str_replace;

/**
 * Amazon Translate behind the translator of eugene-erg/icu-i18n-translator.
 *
 * @internal
 */
final class WithTheTranslatorTest extends TestCase
{
    private static function languages(): FakeHttp
    {
        return (new FakeHttp())->json(['Languages' => [['LanguageCode' => 'en'], ['LanguageCode' => 'de']]]);
    }

    private static function amazon(FakeHttp $http): AmazonTranslator
    {
        $factory = new Psr17Factory();

        return new AmazonTranslator(new AmazonClient(new HttpJsonClient($http, $factory, $factory), new StaticCredentials(new Credentials('AKID', 'secret')), 'us-east-1'));
    }

    #[Test]
    public function anArgumentKeepsItsPlace(): void
    {
        $http = self::languages()->reply(AmazonEcho::of(static fn (string $text): string => str_replace('Hello, ', 'Hallo, ', $text)));

        $translator = (new InMemoryTranslator(providers: [self::amazon($http)]))->translator;

        $this->assertSame('Hallo, Ann!', $translator->translateMessage('Hello, {name}!', ['name' => 'Ann'], 'de', 'en'));
        $this->assertSame('Hello, <span translate="no">0</span>!', $http->body(1)['Text'] ?? null);
    }

    #[Test]
    public function aLostPlaceholderGoesToTheNextProvider(): void
    {
        $http = self::languages()->reply(AmazonEcho::of(static fn (string $text): string => 'Hallo!'));

        $translator = (new InMemoryTranslator(dictionary: ['Hello, ' => 'Servus, '], providers: [self::amazon($http)]))->translator;

        $this->assertSame('Servus, Ann!', $translator->translateMessage('Hello, {name}!', ['name' => 'Ann'], 'de', 'en'));
    }
}
