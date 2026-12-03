<?php

declare(strict_types=1);

namespace EugeneErg\AmazonIcuI18nTranslator\Auth;

use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\CredentialsException;

/**
 * Where the keys come from: given, the environment, or your own (the role of an EC2 instance or an ECS task,
 * a secret manager).
 */
interface CredentialsProviderInterface
{
    /**
     * @throws CredentialsException
     */
    public function credentials(): Credentials;
}
