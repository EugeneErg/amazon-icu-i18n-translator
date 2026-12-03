<?php

declare(strict_types=1);

namespace EugeneErg\AmazonIcuI18nTranslator\Http;

use function in_array;
use function is_numeric;
use function max;
use function min;

/**
 * When to ask again: too many requests and server errors are temporary, by status or by the type of the
 * error; a refused or bad request is not. Waits double each time; a Retry-After header of the server wins, capped by
 * maxDelaySeconds.
 */
final readonly class RetryPolicy
{
    /**
     * @param int<1, max> $maxAttempts
     * @param list<int> $statuses
     * @param list<string> $errorTypes errors Amazon answers with HTTP 400 that are temporary all the same
     */
    public function __construct(
        public int $maxAttempts = 3,
        public float $firstDelaySeconds = 1.0,
        public float $maxDelaySeconds = 30.0,
        public array $statuses = [408, 429, 500, 502, 503, 504],
        public array $errorTypes = ['ThrottlingException', 'TooManyRequestsException', 'ServiceUnavailableException', 'InternalServerException'],
    ) {
    }

    public static function none(): self
    {
        return new self(maxAttempts: 1);
    }

    /**
     * @param string $errorType the error of the answer without its namespace ("ThrottlingException")
     */
    public function shouldRetry(int $status, int $attempt, string $errorType = ''): bool
    {
        return $attempt < $this->maxAttempts && (in_array($status, $this->statuses, true) || in_array($errorType, $this->errorTypes, true));
    }

    /**
     * @param int<1, max> $attempt the attempt that has just failed
     */
    public function delay(int $attempt, string $retryAfter = ''): float
    {
        $delay = is_numeric($retryAfter) ? (float) $retryAfter : $this->firstDelaySeconds * 2 ** ($attempt - 1);

        return max(0.0, min($delay, $this->maxDelaySeconds));
    }
}
