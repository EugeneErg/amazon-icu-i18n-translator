<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\AmazonIcuI18nTranslator\Auth\EnvironmentCredentials;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\CredentialsException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function getenv;
use function putenv;

/**
 * @internal
 */
final class CredentialsTest extends TestCase
{
    private const NAMES = ['AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY', 'AWS_SESSION_TOKEN'];

    /**
     * @var array<string, false|string> the environment before the test
     */
    private array $saved = [];

    protected function setUp(): void
    {
        foreach (self::NAMES as $name) {
            $this->saved[$name] = getenv($name);
            putenv($name);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $name => $value) {
            putenv($value === false ? $name : "{$name}={$value}");
        }
    }

    #[Test]
    public function theEnvironmentGivesTheKeys(): void
    {
        putenv('AWS_ACCESS_KEY_ID=AKID');
        putenv('AWS_SECRET_ACCESS_KEY=secret');

        $credentials = (new EnvironmentCredentials())->credentials();
        $this->assertSame(['AKID', 'secret', null], [$credentials->accessKeyId, $credentials->secretAccessKey, $credentials->sessionToken]);

        putenv('AWS_SESSION_TOKEN=token');
        $this->assertSame('token', (new EnvironmentCredentials())->credentials()->sessionToken);
    }

    #[Test]
    public function missingKeysAreTold(): void
    {
        putenv('AWS_ACCESS_KEY_ID=AKID');

        $this->expectExceptionObject(new CredentialsException('AWS_ACCESS_KEY_ID and AWS_SECRET_ACCESS_KEY are not set.'));

        (new EnvironmentCredentials())->credentials();
    }
}
