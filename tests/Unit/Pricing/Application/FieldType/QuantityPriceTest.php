<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Pricing\Application\FieldType;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Pricing\Application\FieldType\QuantityPrice;
use Yiggle\Hive\Pricing\Domain\FieldType\PriceItem;

final class QuantityPriceTest extends TestCase
{
    public function testPriceIsQuantityTimesUnitPriceInCents(): void
    {
        $price = new QuantityPrice();
        $config = [
            'price' => '15,10',
            'maxQuantity' => 5,
        ];

        self::assertSame(4530, self::total($price->priceItems($config, 3)));
        self::assertSame(4530, self::total($price->priceItems($config, '3')));
        self::assertSame('3 × 15,10', $price->receiptDescription($config, 3));
    }

    public function testIgnoresQuantitiesOutsideTheLimits(): void
    {
        $price = new QuantityPrice();

        self::assertSame([], $price->priceItems([
            'price' => 10,
            'maxQuantity' => 2,
        ], 3));
        self::assertSame([], $price->priceItems([
            'price' => 10,
        ], -1));
        self::assertSame([], $price->priceItems([
            'price' => -10,
        ], 1));
        self::assertNull($price->receiptDescription([
            'price' => 10,
        ], 0));
    }

    /**
     * @param list<PriceItem> $items
     */
    private static function total(array $items): int
    {
        return array_sum(array_map(static fn (PriceItem $item): int => $item->totalCents(), $items));
    }
}
