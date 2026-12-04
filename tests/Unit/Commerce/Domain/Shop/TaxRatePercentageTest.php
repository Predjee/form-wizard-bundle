<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Domain\Shop;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Domain\Shop\TaxRatePercentage;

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
        yield 'whole' => ['21', 2100];
        yield 'one decimal' => ['5.5', 550];
        yield 'decimal comma' => ['5,55', 555];
        yield 'padded' => [' 0 ', 0];
        yield 'hundred' => ['100', 10000];
        yield 'integer' => [9, 900];
    }

    #[DataProvider('valid')]
    public function testAPercentageBecomesBasisPoints(mixed $percentage, int $basisPoints): void
    {
        self::assertSame($basisPoints, TaxRatePercentage::toBasisPoints($percentage));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalid(): iterable
    {
        foreach (['100.01', '101', '-1', '5.555', 'abc', '', '1e2', null, 9.5] as $value) {
            yield var_export($value, true) => [$value];
        }
    }

    #[DataProvider('invalid')]
    public function testAnythingOutside0To100PercentIsRefused(mixed $percentage): void
    {
        self::assertNull(TaxRatePercentage::toBasisPoints($percentage));
    }

    public function testBasisPointsReadAsAPercentage(): void
    {
        self::assertSame('21', TaxRatePercentage::fromBasisPoints(2100));
        self::assertSame('5.5', TaxRatePercentage::fromBasisPoints(550));
        self::assertSame('5.55', TaxRatePercentage::fromBasisPoints(555));
        self::assertSame('0.05', TaxRatePercentage::fromBasisPoints(5));
        self::assertSame('0', TaxRatePercentage::fromBasisPoints(0));
    }
}
