<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;

use function is_string;

/**
 * Answers of TranslateText: the text sent, through a function.
 */
final class AmazonEcho
{
    /**
     * @param Closure(string): string $translate
     *
     * @return callable(array<mixed>): array<mixed>
     */
    public static function of(Closure $translate, string $detected = 'en'): callable
    {
        return static fn (array $body): array => [
            'TranslatedText' => $translate(is_string($body['Text'] ?? null) ? $body['Text'] : ''),
            'SourceLanguageCode' => $body['SourceLanguageCode'] === 'auto' ? $detected : $body['SourceLanguageCode'],
            'TargetLanguageCode' => $body['TargetLanguageCode'] ?? '',
        ];
    }
}
