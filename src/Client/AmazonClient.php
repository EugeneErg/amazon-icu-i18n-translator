<?php

declare(strict_types=1);

namespace EugeneErg\AmazonIcuI18nTranslator\Client;

use Closure;
use DateTimeImmutable;
use EugeneErg\AmazonIcuI18nTranslator\Auth\CredentialsProviderInterface;
use EugeneErg\AmazonIcuI18nTranslator\Auth\SignatureV4;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\ProviderExceptionInterface;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;

use function is_array;
use function is_string;
use function json_encode;
use function rtrim;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * The Amazon Translate API, signed with Signature Version 4: no AWS SDK needed.
 */
final readonly class AmazonClient
{
    private const TARGET = 'AWSShineFrontendService_20170701.';

    private HttpJsonClient $http;

    private string $endpoint;

    private SignatureV4 $signature;

    /**
     * @var Closure(): DateTimeImmutable
     */
    private Closure $now;

    /**
     * @param string|null $endpoint another address (a VPC endpoint, LocalStack); https://translate.{region}.amazonaws.com by default
     * @param (Closure(): DateTimeImmutable)|null $now the time of the signature; replaced in tests
     */
    public function __construct(
        HttpJsonClient $http,
        private CredentialsProviderInterface $credentials,
        string $region,
        string|null $endpoint = null,
        Closure|null $now = null,
    ) {
        $this->http = $http->named('Amazon Translate');
        $this->endpoint = rtrim($endpoint ?? "https://translate.{$region}.amazonaws.com", '/') . '/';
        $this->signature = new SignatureV4($region, 'translate');
        $this->now = $now ?? static fn (): DateTimeImmutable => new DateTimeImmutable();
    }

    /**
     * @throws ProviderExceptionInterface
     */
    public function translate(TranslateRequest $request): TranslatedText
    {
        $answer = $this->call('TranslateText', $request->body());
        $text = $answer['TranslatedText'] ?? null;
        $source = $answer['SourceLanguageCode'] ?? '';

        if (!is_string($text) || !is_string($source)) {
            throw new InvalidResponseException('Amazon Translate answered no translated text.');
        }

        return new TranslatedText($text, $source);
    }

    /**
     * The codes of the languages it translates, both ways, every page.
     *
     * @return list<string>
     *
     * @throws ProviderExceptionInterface
     */
    public function languages(): array
    {
        $codes = [];
        $token = null;

        do {
            $answer = $this->call('ListLanguages', ['MaxResults' => 500] + ($token === null ? [] : ['NextToken' => $token]));
            $languages = $answer['Languages'] ?? null;

            foreach (is_array($languages) ? $languages : throw new InvalidResponseException('Amazon Translate answered no languages.') as $language) {
                $code = is_array($language) ? $language['LanguageCode'] ?? null : null;
                $codes[] = is_string($code) ? $code : throw new InvalidResponseException('Amazon Translate answered a language without a code.');
            }

            $token = $answer['NextToken'] ?? null;
        } while (is_string($token) && $token !== '');

        return $codes;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<mixed>
     *
     * @throws ProviderExceptionInterface
     */
    private function call(string $action, array $body): array
    {
        $json = json_encode($body, JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
        $headers = $this->signature->sign(
            'POST',
            $this->endpoint,
            ['Content-Type' => 'application/x-amz-json-1.1', 'X-Amz-Target' => self::TARGET . $action],
            $json,
            $this->credentials->credentials(),
            ($this->now)(),
        );

        return $this->http->postRaw($this->endpoint, $json, $headers);
    }
}
