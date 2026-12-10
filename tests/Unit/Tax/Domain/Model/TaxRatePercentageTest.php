<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Tax\Domain\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Tax\Domain\Model\TaxRatePercentage;

/**
 * Same cases as `tests/js/tax_rates.test.mjs`, so the admin refuses what the server refuses.
 */
final class TaxRatePercentageTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, int}>
     */
    public static function valid(): iterable
    {
        yield 'whole' => ['21', 210000];
        yield 'one decimal' => ['5.5', 55000];
        yield 'decimal comma' => ['5,55', 55500];
        yield 'three decimals' => ['8.875', 88750];
        yield 'four decimals' => ['9,9975', 99975];
        yield 'padded' => [' 0 ', 0];
        yield 'hundred' => ['100', 1000000];
        yield 'integer' => [9, 90000];
    }

    #[DataProvider('valid')]
    public function testAPercentageBecomesPartsPerMillion(mixed $percentage, int $ppm): void
    {
        self::assertSame($ppm, TaxRatePercentage::toPpm($percentage));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalid(): iterable
    {
        foreach (['100.01', '101', '-1', '5.55555', 'abc', '', '1e2', null, 9.5] as $value) {
            yield var_export($value, true) => [$value];
        }
    }

    #[DataProvider('invalid')]
    public function testAnythingOutside0To100PercentIsRefused(mixed $percentage): void
    {
        self::assertNull(TaxRatePercentage::toPpm($percentage));
    }

    public function testBasisPointsReadAsAPercentage(): void
    {
        self::assertSame('21', TaxRatePercentage::fromPpm(210000));
        self::assertSame('8.875', TaxRatePercentage::fromPpm(88750));
        self::assertSame('5.5', TaxRatePercentage::fromBasisPoints(550));
        self::assertSame('5.55', TaxRatePercentage::fromBasisPoints(555));
        self::assertSame('0.05', TaxRatePercentage::fromBasisPoints(5));
        self::assertSame('0', TaxRatePercentage::fromBasisPoints(0));
    }
}
