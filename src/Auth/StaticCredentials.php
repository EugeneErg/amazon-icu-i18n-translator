<?php

declare(strict_types=1);

namespace EugeneErg\AmazonIcuI18nTranslator\Auth;

final readonly class StaticCredentials implements CredentialsProviderInterface
{
    public function __construct(private Credentials $credentials)
    {
    }

    public function credentials(): Credentials
    {
        return $this->credentials;
    }
}
