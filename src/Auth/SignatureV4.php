<?php

declare(strict_types=1);

namespace EugeneErg\AmazonIcuI18nTranslator\Auth;

use DateTimeImmutable;
use DateTimeZone;

use function array_keys;
use function explode;
use function hash;
use function hash_hmac;
use function implode;
use function ksort;
use function parse_url;
use function preg_replace;
use function rawurldecode;
use function rawurlencode;
use function sort;
use function str_replace;
use function strtolower;
use function trim;

/**
 * Signature Version 4 of AWS: the headers that sign a request with an access key.
 *
 * @see https://docs.aws.amazon.com/IAM/latest/UserGuide/create-signed-request.html
 */
final readonly class SignatureV4
{
    public function __construct(
        private string $region,
        private string $service,
    ) {
    }

    private static function path(string $path): string
    {
        return $path === '' ? '/' : str_replace('%2F', '/', rawurlencode($path));
    }

    private static function query(string $query): string
    {
        if ($query === '') {
            return '';
        }

        $pairs = [];

        foreach (explode('&', $query) as $pair) {
            [$name, $value] = explode('=', $pair, 2) + [1 => ''];
            $pairs[] = rawurlencode(rawurldecode($name)) . '=' . rawurlencode(rawurldecode($value));
        }

        sort($pairs);

        return implode('&', $pairs);
    }

    /**
     * @param array<string, string> $headers the headers to sign; Host is added
     *
     * @return array<string, string> the headers to send: those given, Host, X-Amz-Date, X-Amz-Security-Token
     *                               for temporary credentials, and Authorization
     */
    public function sign(string $method, string $url, array $headers, string $body, Credentials $credentials, DateTimeImmutable $time): array
    {
        $time = $time->setTimezone(new DateTimeZone('UTC'));
        $amzDate = $time->format('Ymd\\THis\\Z');
        $date = $time->format('Ymd');
        $parts = parse_url($url);
        $headers['Host'] = ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $headers['X-Amz-Date'] = $amzDate;

        if ($credentials->sessionToken !== null) {
            $headers['X-Amz-Security-Token'] = $credentials->sessionToken;
        }

        $canonical = [];

        foreach ($headers as $name => $value) {
            $canonical[strtolower($name)] = (string) preg_replace('/\\s+/', ' ', trim($value));
        }

        ksort($canonical);
        $signedHeaders = implode(';', array_keys($canonical));
        $canonicalHeaders = '';

        foreach ($canonical as $name => $value) {
            $canonicalHeaders .= "{$name}:{$value}\n";
        }

        $scope = "{$date}/{$this->region}/{$this->service}/aws4_request";
        $request = implode("\n", [
            $method,
            self::path($parts['path'] ?? '/'),
            self::query($parts['query'] ?? ''),
            $canonicalHeaders,
            $signedHeaders,
            hash('sha256', $body),
        ]);
        $toSign = implode("\n", ['AWS4-HMAC-SHA256', $amzDate, $scope, hash('sha256', $request)]);
        $key = hash_hmac('sha256', 'aws4_request', hash_hmac('sha256', $this->service, hash_hmac('sha256', $this->region, hash_hmac('sha256', $date, 'AWS4' . $credentials->secretAccessKey, true), true), true), true);

        $headers['Authorization'] = "AWS4-HMAC-SHA256 Credential={$credentials->accessKeyId}/{$scope}, SignedHeaders={$signedHeaders}, Signature=" . hash_hmac('sha256', $toSign, $key);

        return $headers;
    }
}
