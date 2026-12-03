<?php

declare(strict_types=1);

namespace EugeneErg\AmazonIcuI18nTranslator\Exceptions;

use RuntimeException;

/**
 * Amazon Translate could not be reached or refused: a network error or an HTTP error status, its code the status.
 */
final class TransportException extends RuntimeException implements AmazonExceptionInterface
{
}
