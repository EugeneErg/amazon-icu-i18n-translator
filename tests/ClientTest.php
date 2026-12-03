<?php

declare(strict_types=1);

namespace Tests;

use DateTimeImmutable;
use EugeneErg\AmazonIcuI18nTranslator\Auth\Credentials;
use EugeneErg\AmazonIcuI18nTranslator\Auth\StaticCredentials;
use EugeneErg\AmazonIcuI18nTranslator\Client\AmazonClient;
use EugeneErg\AmazonIcuI18nTranslator\Client\TranslateRequest;
use EugeneErg\AmazonIcuI18nTranslator\Formality;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeHttp;

/**
 * @internal
 */
final class ClientTest extends TestCase
{
    private static function client(FakeHttp $http, string|null $endpoint = null): AmazonClient
    {
        $factory = new Psr17Factory();

        return new AmazonClient(
            new HttpJsonClient($http, $factory, $factory),
            new StaticCredentials(new Credentials('AKID', 'secret')),
            'eu-central-1',
            $endpoint,
            static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-03T10:00:00Z'),
        );
    }

    #[Test]
    public function aTranslationIsASignedCallOfTranslateText(): void
    {
        $http = (new FakeHttp())->json(['TranslatedText' => 'Hallo', 'SourceLanguageCode' => 'en', 'TargetLanguageCode' => 'de']);

        $result = self::client($http)->translate(new TranslateRequest('Hello', 'de', 'en', Formality::Formal, true, true, ['brands']));

        $request = $http->requests[0];
        $this->assertSame('https://translate.eu-central-1.amazonaws.com/', (string) $request->getUri());
        $this->assertSame('AWSShineFrontendService_20170701.TranslateText', $request->getHeaderLine('X-Amz-Target'));
        $this->assertSame('application/x-amz-json-1.1', $request->getHeaderLine('Content-Type'));
        $this->assertSame('20261203T100000Z', $request->getHeaderLine('X-Amz-Date'));
        $this->assertStringStartsWith('AWS4-HMAC-SHA256 Credential=AKID/20261203/eu-central-1/translate/aws4_request, SignedHeaders=content-type;host;x-amz-date;x-amz-target, Signature=', $request->getHeaderLine('Authorization'));
        $this->assertSame([
            'Text' => 'Hello',
            'SourceLanguageCode' => 'en',
            'TargetLanguageCode' => 'de',
            'Settings' => ['Formality' => 'FORMAL', 'Profanity' => 'MASK', 'Brevity' => 'ON'],
            'TerminologyNames' => ['brands'],
        ], $http->body(0));
        $this->assertSame(['Hallo', 'en'], [$result->text, $result->sourceLanguage]);
    }

    #[Test]
    public function withoutASourceTheLanguageIsDetected(): void
    {
        $http = (new FakeHttp())->json(['TranslatedText' => 'Hallo', 'SourceLanguageCode' => 'fr']);

        $result = self::client($http, 'http://localhost:4566')->translate(new TranslateRequest('Bonjour', 'de'));

        $this->assertSame('http://localhost:4566/', (string) $http->requests[0]->getUri());
        $this->assertSame(['Text' => 'Bonjour', 'SourceLanguageCode' => 'auto', 'TargetLanguageCode' => 'de'], $http->body(0));
        $this->assertSame('fr', $result->sourceLanguage);
    }

    #[Test]
    public function anAnswerWithoutTextIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('Amazon Translate answered no translated text.'));

        self::client((new FakeHttp())->json(['SourceLanguageCode' => 'en']))->translate(new TranslateRequest('x', 'de'));
    }

    #[Test]
    public function languagesAreReadPageByPage(): void
    {
        $http = (new FakeHttp())
            ->json(['Languages' => [['LanguageName' => 'German', 'LanguageCode' => 'de'], ['LanguageCode' => 'zh-TW']], 'NextToken' => 'p2'])
            ->json(['Languages' => [['LanguageCode' => 'fr-CA']]]);

        $this->assertSame(['de', 'zh-TW', 'fr-CA'], self::client($http)->languages());
        $this->assertSame('AWSShineFrontendService_20170701.ListLanguages', $http->requests[0]->getHeaderLine('X-Amz-Target'));
        $this->assertSame(['MaxResults' => 500], $http->body(0));
        $this->assertSame(['MaxResults' => 500, 'NextToken' => 'p2'], $http->body(1));
    }

    #[Test]
    public function anAnswerWithoutLanguagesIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('Amazon Translate answered no languages.'));

        self::client((new FakeHttp())->json([]))->languages();
    }

    #[Test]
    public function aLanguageWithoutACodeIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('Amazon Translate answered a language without a code.'));

        self::client((new FakeHttp())->json(['Languages' => [['LanguageName' => 'German']]]))->languages();
    }

    #[Test]
    public function theTimeOfTheSignatureIsNowByDefault(): void
    {
        $factory = new Psr17Factory();
        $http = (new FakeHttp())->json(['Languages' => []]);

        (new AmazonClient(new HttpJsonClient($http, $factory, $factory), new StaticCredentials(new Credentials('AKID', 'secret')), 'us-east-1'))->languages();

        $this->assertMatchesRegularExpression('/^\\d{8}T\\d{6}Z$/', $http->requests[0]->getHeaderLine('X-Amz-Date'));
    }
}
