<?php

declare(strict_types=1);

namespace Tests;

use DateTimeImmutable;
use EugeneErg\AmazonIcuI18nTranslator\Auth\Credentials;
use EugeneErg\AmazonIcuI18nTranslator\Auth\SignatureV4;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class SignatureV4Test extends TestCase
{
    /**
     * The example of the AWS documentation: IAM ListUsers, signed on 2015-08-30 12:36 UTC.
     */
    #[Test]
    public function theExampleOfAwsIsSignedAsAwsSignsIt(): void
    {
        $headers = (new SignatureV4('us-east-1', 'iam'))->sign(
            'GET',
            'https://iam.amazonaws.com/?Version=2010-05-08&Action=ListUsers',
            ['Content-Type' => 'application/x-www-form-urlencoded; charset=utf-8'],
            '',
            new Credentials('AKIDEXAMPLE', 'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY'),
            new DateTimeImmutable('2015-08-30T12:36:00Z'),
        );

        $this->assertSame([
            'Content-Type' => 'application/x-www-form-urlencoded; charset=utf-8',
            'Host' => 'iam.amazonaws.com',
            'X-Amz-Date' => '20150830T123600Z',
            'Authorization' => 'AWS4-HMAC-SHA256 Credential=AKIDEXAMPLE/20150830/us-east-1/iam/aws4_request, SignedHeaders=content-type;host;x-amz-date, Signature=5d672d79c15b13162d9279b0855cfba6789a8edb4c82c400e06b5924a6f2b5d7',
        ], $headers);
    }

    #[Test]
    public function aSessionTokenIsSignedAndSent(): void
    {
        $headers = (new SignatureV4('eu-west-1', 'translate'))->sign(
            'POST',
            'http://localhost:4566',
            [],
            '{}',
            new Credentials('AKID', 'secret', 'token'),
            new DateTimeImmutable('2026-12-03T10:00:00+03:00'),
        );

        $this->assertSame('localhost:4566', $headers['Host']);
        $this->assertSame('20261203T070000Z', $headers['X-Amz-Date']);
        $this->assertSame('token', $headers['X-Amz-Security-Token']);
        $this->assertStringContainsString('Credential=AKID/20261203/eu-west-1/translate/aws4_request, SignedHeaders=host;x-amz-date;x-amz-security-token, Signature=', $headers['Authorization']);
    }
}
