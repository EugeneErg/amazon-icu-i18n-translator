<?php

declare(strict_types=1);

namespace EugeneErg\AmazonIcuI18nTranslator\Auth;

use SensitiveParameter;

/**
 * An access key of AWS, with the session token of temporary credentials.
 */
final readonly class Credentials
{
    public function __construct(
        public string $accessKeyId,
        #[SensitiveParameter]
        public string $secretAccessKey,
        #[SensitiveParameter]
        public string|null $sessionToken = null,
    ) {
    }
}
