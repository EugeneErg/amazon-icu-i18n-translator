<?php

declare(strict_types=1);

namespace EugeneErg\AmazonIcuI18nTranslator\Auth;

use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\CredentialsException;

use function getenv;
use function is_string;

/**
 * AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY and AWS_SESSION_TOKEN, as AWS tools read them; Lambda sets them.
 */
final readonly class EnvironmentCredentials implements CredentialsProviderInterface
{
    public function credentials(): Credentials
    {
        $id = getenv('AWS_ACCESS_KEY_ID');
        $secret = getenv('AWS_SECRET_ACCESS_KEY');
        $token = getenv('AWS_SESSION_TOKEN');

        if (!is_string($id) || $id === '' || !is_string($secret) || $secret === '') {
            throw new CredentialsException('AWS_ACCESS_KEY_ID and AWS_SECRET_ACCESS_KEY are not set.');
        }

        return new Credentials($id, $secret, is_string($token) && $token !== '' ? $token : null);
    }
}
