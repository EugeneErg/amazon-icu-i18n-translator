<?php

declare(strict_types=1);

namespace EugeneErg\AmazonIcuI18nTranslator\Exceptions;

use RuntimeException;

/**
 * Amazon Translate answered something this package does not understand.
 */
final class InvalidResponseException extends RuntimeException implements AmazonExceptionInterface
{
}
