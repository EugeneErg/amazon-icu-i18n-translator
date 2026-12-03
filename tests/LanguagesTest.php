<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\AmazonIcuI18nTranslator\Languages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class LanguagesTest extends TestCase
{
    private static function languages(): Languages
    {
        return new Languages(['de', 'pt', 'pt-PT', 'es', 'es-MX', 'zh', 'zh-TW']);
    }

    #[Test]
    #[DataProvider('provideALocaleIsTheClosestCodeCases')]
    public function aLocaleIsTheClosestCode(string $locale, string|null $code): void
    {
        $this->assertSame($code, self::languages()->code($locale));
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function provideALocaleIsTheClosestCodeCases(): iterable
    {
        yield 'plain' => ['de_AT', 'de'];

        yield 'Brazilian is plain Portuguese' => ['pt_BR', 'pt'];

        yield 'European by region' => ['pt_PT', 'pt-PT'];

        yield 'Mexican Spanish' => ['es_MX', 'es-MX'];

        yield 'traditional by script' => ['zh_Hant', 'zh-TW'];

        yield 'traditional by region' => ['zh_HK', 'zh-TW'];

        yield 'simplified' => ['zh_CN', 'zh'];

        yield 'simplified by script' => ['zh_Hans', 'zh'];

        yield 'unknown' => ['tlh', null];
    }

    #[Test]
    public function codesBecomeLocales(): void
    {
        $this->assertSame('zh_TW', Languages::locale('zh-TW'));
        $this->assertSame('fr_CA', Languages::locale('fr-CA'));
        $this->assertCount(7, self::languages()->all());
    }

    #[Test]
    public function withoutSimplifiedChineseThereIsNone(): void
    {
        $this->assertNull((new Languages(['zh-TW']))->code('zh'));
    }
}
