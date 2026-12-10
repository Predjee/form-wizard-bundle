<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Shared\Domain\Tax;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

final class TaxCategoryTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, ?TaxCategory}>
     */
    public static function settings(): iterable
    {
        yield 'standard' => ['standard', TaxCategory::Standard];
        yield 'second reduced' => ['reduced_2', TaxCategory::SecondReduced];
        yield 'exempt' => ['exempt', TaxCategory::Exempt];
        yield 'a 0.5 rate, which the migration converts' => ['21', null];
        yield 'a number' => [0, null];
        yield 'none' => ['', null];
        yield 'missing' => [null, null];
        yield 'unknown' => ['12', null];
        yield 'not a scalar' => [['standard'], null];
    }

    #[DataProvider('settings')]
    public function testReadsThePriceFieldSetting(mixed $setting, ?TaxCategory $expected): void
    {
        self::assertSame($expected, TaxCategory::fromConfig($setting));
    }
}
