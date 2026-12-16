<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Pricing\Application;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Pricing\Application\PendingReceipt;
use Yiggle\Hive\Pricing\Application\PricedAmount;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;
use Yiggle\Hive\Tests\Support\Tax\EuVatTaxes;

final class PendingReceiptTest extends TestCase
{
    public function testEveryLineIsTaxedForWhatItSells(): void
    {
        $receipt = new PendingReceipt();
        $config = [
            TaxCategory::CONFIG_KEY => TaxCategory::Standard->value,
        ];
        $receipt->addTaxed(1000, $config, self::line('Ticket'));
        $receipt->addTaxed(1000, [
            ...$config,
            SupplyKind::CONFIG_KEY => SupplyKind::VirtualEvent->value,
        ], self::line('Livestream'));
        $receipt->addTaxed(1000, $config, self::line('Recording'), itemSupplyKind: SupplyKind::VirtualEvent);

        $lines = $receipt->price(EuVatTaxes::quoter(), static fn (): CustomerTaxProfile => new CustomerTaxProfile('BE'))->lines();

        self::assertSame(
            [
                'Ticket' => ['NL', SupplyKind::Admission],
                'Livestream' => ['BE', SupplyKind::VirtualEvent],
                'Recording' => ['BE', SupplyKind::VirtualEvent],
            ],
            array_combine(
                array_map(static fn (ReceiptLine $line): string => $line->label, $lines),
                array_map(static fn (ReceiptLine $line): array => [$line->vatParts[0]->tax->jurisdiction->code(), $line->vatParts[0]->tax->supplyKind], $lines),
            ),
        );
    }

    /**
     * @return \Closure(PricedAmount): ReceiptLine
     */
    private static function line(string $label): \Closure
    {
        return static fn (PricedAmount $amount): ReceiptLine => new ReceiptLine($label, $amount->grossMinor, vatParts: $amount->vatParts);
    }
}
