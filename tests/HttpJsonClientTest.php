<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\AmazonIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\AmazonIcuI18nTranslator\Exceptions\TransportException;
use EugeneErg\AmazonIcuI18nTranslator\Http\HttpJsonClient;
use EugeneErg\AmazonIcuI18nTranslator\Http\RetryPolicy;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeHttp;
use Tests\Support\NetworkError;

/**
 * @internal
 */
final class HttpJsonClientTest extends TestCase
{
    /**
     * @var list<float>
     */
    private array $slept = [];

    #[Test]
    public function postsTheBodyWithTheHeaders(): void
    {
        $http = (new FakeHttp())->json(['ok' => true]);

        $this->assertSame(['ok' => true], $this->client($http)->post('https://x.test/', '{"a":1}', ['X-Amz-Target' => 't', 'Authorization' => 'k']));
        $this->assertSame('POST', $http->requests[0]->getMethod());
        $this->assertSame('{"a":1}', (string) $http->requests[0]->getBody());
        $this->assertSame('t', $http->requests[0]->getHeaderLine('X-Amz-Target'));
        $this->assertSame('k', $http->requests[0]->getHeaderLine('Authorization'));
    }

    #[Test]
    public function asksAgainOnATemporaryError(): void
    {
        $http = (new FakeHttp())
            ->raw('busy', 503, ['Retry-After' => '2'])
            ->json(['__type' => 'com.amazonaws.translate#ThrottlingException', 'message' => 'Rate exceeded'], 400)
            ->json([1]);

        $this->assertSame([1], $this->client($http)->post('https://x.test/', '{}', []));
        $this->assertSame([2.0, 2.0], $this->slept);
        $this->assertCount(3, $http->requests);
    }

    #[Test]
    public function givesUpAfterTheLastAttempt(): void
    {
        $http = (new FakeHttp())->raw('a', 503)->raw('b', 503)->raw('c', 503);

        $this->expectExceptionObject(new TransportException('Amazon Translate answered HTTP 503: c', 503));

        $this->client($http)->post('https://x.test/', '{}', []);
    }

    #[Test]
    public function theTypeAndMessageOfAnErrorAreTold(): void
    {
        $http = (new FakeHttp())
            ->json(['__type' => 'com.amazonaws.translate#UnsupportedLanguagePairException', 'message' => 'Unsupported language pair: en to xx.'], 400)
            ->json(['__type' => 'AccessDeniedException', 'Message' => 'No access'], 400)
            ->json(['__type' => 'InvalidRequestException'], 400)
            ->json(['odd' => true], 400)
            ->raw('"odd"', 400)
            ->raw('<html>', 403);
        $messages = [];

        for ($i = 0; $i < 6; ++$i) {
            try {
                $this->client($http)->post('https://x.test/', '{}', []);
            } catch (TransportException $exception) {
                $messages[] = $exception->getMessage();
            }
        }

        $this->assertSame([
            'Amazon Translate answered HTTP 400: UnsupportedLanguagePairException: Unsupported language pair: en to xx.',
            'Amazon Translate answered HTTP 400: AccessDeniedException: No access',
            'Amazon Translate answered HTTP 400: InvalidRequestException',
            'Amazon Translate answered HTTP 400: {"odd":true}',
            'Amazon Translate answered HTTP 400: "odd"',
            'Amazon Translate answered HTTP 403: <html>',
        ], $messages);
    }

    #[Test]
    public function aNetworkErrorIsATransportError(): void
    {
        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('The request to Amazon Translate failed: refused');

        $this->client((new FakeHttp())->fail(new NetworkError('refused')))->post('https://x.test/', '{}', []);
    }

    #[Test]
    public function anAnswerMustBeAJsonArrayOrObject(): void
    {
        try {
            $this->client((new FakeHttp())->raw('<html>'))->post('https://x.test/', '{}', []);
            self::fail('No exception.');
        } catch (InvalidResponseException $exception) {
            $this->assertSame('Amazon Translate answered with invalid JSON.', $exception->getMessage());
        }

        $this->expectExceptionObject(new InvalidResponseException('Amazon Translate answered with a JSON scalar.'));
        $this->client((new FakeHttp())->raw('"text"'))->post('https://x.test/', '{}', []);
    }

    #[Test]
    public function theRetryPolicyWaitsLongerEachTime(): void
    {
        $policy = new RetryPolicy(maxAttempts: 4, firstDelaySeconds: 0.5, maxDelaySeconds: 1.5);

        $this->assertSame(0.5, $policy->delay(1));
        $this->assertSame(1.0, $policy->delay(2));
        $this->assertSame(1.5, $policy->delay(3));
        $this->assertSame(1.5, $policy->delay(1, '90'));
        $this->assertTrue($policy->shouldRetry(429, 3));
        $this->assertTrue($policy->shouldRetry(400, 1, 'TooManyRequestsException'));
        $this->assertFalse($policy->shouldRetry(400, 1, 'InvalidRequestException'));
        $this->assertFalse($policy->shouldRetry(429, 4));
        $this->assertFalse(RetryPolicy::none()->shouldRetry(429, 1));
    }

    #[Test]
    public function theDefaultSleepWaits(): void
    {
        $factory = new Psr17Factory();
        $client = new HttpJsonClient((new FakeHttp())->raw('', 503, ['Retry-After' => '0'])->json([]), $factory, $factory);

        $this->assertSame([], $client->post('https://x.test/', '{}', []));
    }

    private function client(FakeHttp $http): HttpJsonClient
    {
        $factory = new Psr17Factory();

        return new HttpJsonClient($http, $factory, $factory, sleep: function (float $seconds): void {
            $this->slept[] = $seconds;
        });
    }
}
