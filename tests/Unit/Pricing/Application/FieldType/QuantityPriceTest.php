<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Pricing\Application\FieldType;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Pricing\Application\FieldType\QuantityPrice;
use Yiggle\Hive\Pricing\Domain\FieldType\PriceItem;
use Yiggle\Hive\Shared\Domain\Money\Currency;

final class QuantityPriceTest extends TestCase
{
    public function testPriceIsQuantityTimesUnitPriceInMinor(): void
    {
        $price = new QuantityPrice();
        $config = [
            'price' => '15,10',
            'maxQuantity' => 5,
        ];

        self::assertSame(4530, self::total($price->priceItems($config, 3, self::euro())));
        self::assertSame(4530, self::total($price->priceItems($config, '3', self::euro())));
        self::assertSame('3 × 15,10', $price->receiptDescription($config, 3, self::euro()));
    }

    public function testThePriceFollowsTheMinorUnitOfTheCurrency(): void
    {
        $price = new QuantityPrice();
        $config = [
            'price' => '1500',
            'maxQuantity' => 5,
        ];

        self::assertSame(3000, self::total($price->priceItems($config, 2, Currency::of('JPY'))));
        self::assertSame('2 × 1.500', $price->receiptDescription($config, 2, Currency::of('JPY')));
        self::assertSame(2500, self::total($price->priceItems([
            'price' => '1.25',
        ], 2, Currency::of('KWD'))));
    }

    public function testIgnoresQuantitiesOutsideTheLimits(): void
    {
        $price = new QuantityPrice();

        self::assertSame([], $price->priceItems([
            'price' => 10,
            'maxQuantity' => 2,
        ], 3, self::euro()));
        self::assertSame([], $price->priceItems([
            'price' => 10,
        ], -1, self::euro()));
        self::assertSame([], $price->priceItems([
            'price' => -10,
        ], 1, self::euro()));
        self::assertNull($price->receiptDescription([
            'price' => 10,
        ], 0, self::euro()));
    }

    /**
     * @param list<PriceItem> $items
     */
    private static function total(array $items): int
    {
        return array_sum(array_map(static fn (PriceItem $item): int => $item->totalMinor(), $items));
    }

    private static function euro(): Currency
    {
        return Currency::of('EUR');
    }
}
