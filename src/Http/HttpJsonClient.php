<?php

declare(strict_types=1);

namespace EugeneErg\AmazonIcuI18nTranslator\Http;

use Closure;
use EugeneErg\AmazonIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\AmazonIcuI18nTranslator\Exceptions\TransportException;
use JsonException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

use function array_filter;
use function implode;
use function is_array;
use function is_string;
use function json_decode;
use function mb_substr;
use function strrchr;
use function substr;
use function usleep;

use const JSON_THROW_ON_ERROR;

/**
 * Posts a body (signed by the caller) and decodes the JSON answer, asking again on temporary errors.
 * Headers, and so keys and signatures, never get into exceptions; the service's error message does.
 */
final readonly class HttpJsonClient
{
    /**
     * @var Closure(float): void
     */
    private Closure $sleep;

    /**
     * @param (Closure(float): void)|null $sleep waits the given seconds; replaced in tests
     */
    public function __construct(
        private ClientInterface $client,
        private RequestFactoryInterface $requestFactory,
        private StreamFactoryInterface $streamFactory,
        private RetryPolicy $retryPolicy = new RetryPolicy(),
        Closure|null $sleep = null,
    ) {
        $this->sleep = $sleep ?? static function (float $seconds): void {
            usleep((int) ($seconds * 1_000_000));
        };
    }

    /**
     * @return array<mixed>
     *
     * @throws InvalidResponseException
     */
    private static function decode(string $content): array
    {
        try {
            $decoded = json_decode($content, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidResponseException('Amazon Translate answered with invalid JSON.', previous: $exception);
        }

        return is_array($decoded) ? $decoded : throw new InvalidResponseException('Amazon Translate answered with a JSON scalar.');
    }

    /**
     * The type (without its namespace) and the message of an error answer
     * ({"__type": "com.amazonaws…#UnsupportedLanguagePairException", "message": …}), else the start of the answer.
     *
     * @return array{string, string}
     */
    private static function error(string $content): array
    {
        try {
            $decoded = json_decode($content, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return ['', mb_substr($content, 0, 500)];
        }

        $type = is_array($decoded) ? $decoded['__type'] ?? null : null;
        $type = is_string($type) ? substr((string) strrchr('#' . $type, '#'), 1) : '';
        $message = is_array($decoded) ? $decoded['message'] ?? $decoded['Message'] ?? null : null;

        return [$type, is_string($message) ? $message : ($type === '' ? mb_substr($content, 0, 500) : '')];
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array<mixed>
     *
     * @throws InvalidResponseException
     * @throws TransportException
     */
    public function post(string $url, string $body, array $headers): array
    {
        $request = $this->requestFactory->createRequest('POST', $url)->withBody($this->streamFactory->createStream($body));

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        for ($attempt = 1;; ++$attempt) {
            try {
                $response = $this->client->sendRequest($request);
            } catch (ClientExceptionInterface $exception) {
                throw new TransportException('The request to Amazon Translate failed: ' . $exception->getMessage(), previous: $exception);
            }

            $status = $response->getStatusCode();
            $content = (string) $response->getBody();

            if ($status < 400) {
                return self::decode($content);
            }

            [$type, $message] = self::error($content);

            if (!$this->retryPolicy->shouldRetry($status, $attempt, $type)) {
                throw new TransportException("Amazon Translate answered HTTP {$status}: " . implode(': ', array_filter([$type, $message], static fn (string $part): bool => $part !== '')), $status);
            }

            ($this->sleep)($this->retryPolicy->delay($attempt, $response->getHeaderLine('Retry-After')));
        }
    }
}
