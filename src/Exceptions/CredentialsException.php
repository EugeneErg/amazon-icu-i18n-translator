<?php

declare(strict_types=1);

namespace EugeneErg\AmazonIcuI18nTranslator\Exceptions;

use RuntimeException;

/**
 * No credentials where they were looked for.
 */
final class CredentialsException extends RuntimeException implements AmazonExceptionInterface
{
}
