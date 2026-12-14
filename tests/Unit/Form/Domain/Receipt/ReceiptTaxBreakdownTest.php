<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Domain\Receipt;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Receipt\Receipt;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Form\Domain\Vat\VatPart;
use Yiggle\Hive\Shared\Domain\Tax\TaxBreakdownRow;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Shared\Domain\Tax\TaxRowKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;

final class ReceiptTaxBreakdownTest extends TestCase
{
    public function testASellerWhoChargesNoTaxHasOneExemptRowForEveryCategory(): void
    {
        $receipt = self::receipt(
            self::line('Ticket', 1000, new TaxDecision(TaxCategory::Standard, 0, TaxJurisdiction::country('NL'), TaxScheme::Exempt, taxName: 'vat')),
            self::line('Book', 500, new TaxDecision(TaxCategory::Reduced, 0, TaxJurisdiction::country('NL'), TaxScheme::Exempt, taxName: 'vat')),
        );

        $rows = $receipt->getVatBreakdown();
        self::assertCount(1, $rows);
        self::assertSame(TaxRowKind::Exempt, $rows[0]->kind);
        self::assertSame([1500, 0, 1500], [$rows[0]->netMinor, $rows[0]->taxMinor, $rows[0]->grossMinor]);
        self::assertEquals($rows, $receipt->getTaxIncludedRows());
    }

    public function testCategoriesWithTheSameRateShareARow(): void
    {
        $receipt = self::receipt(
            self::line('Ticket', 1210, new TaxDecision(TaxCategory::Standard, 210000, TaxJurisdiction::country('NL'), TaxScheme::Origin, taxName: 'vat')),
            self::line('Book', 1000, new TaxDecision(TaxCategory::Zero, 0, TaxJurisdiction::country('NL'), TaxScheme::Origin, taxName: 'vat')),
            self::line('Shirt', 1210, new TaxDecision(TaxCategory::Standard, 210000, TaxJurisdiction::country('NL'), TaxScheme::Origin, taxName: 'vat')),
        );

        self::assertSame([[2420, 420], [1000, 0]], array_map(static fn (TaxBreakdownRow $row): array => [$row->grossMinor, $row->taxMinor], $receipt->getVatBreakdown()));
        self::assertCount(1, $receipt->getTaxIncludedRows());
        self::assertSame(420, $receipt->getVatMinor());
        self::assertFalse($receipt->notesReverseCharge());
    }

    public function testAReverseChargeIsNotedAndNeverToldToAConsumer(): void
    {
        $receipt = self::receipt(self::line('Course', 1000, new TaxDecision(TaxCategory::Standard, 0, TaxJurisdiction::country('BE'), TaxScheme::ReverseCharge, taxName: 'vat')));

        self::assertTrue($receipt->notesReverseCharge());
        self::assertSame([], $receipt->getTaxIncludedRows());
    }

    private static function line(string $label, int $grossMinor, TaxDecision $tax): ReceiptLine
    {
        return new ReceiptLine($label, $grossMinor, vatParts: [VatPart::forLine($tax, $grossMinor, true)]);
    }

    private static function receipt(ReceiptLine ...$lines): Receipt
    {
        return new Receipt(array_values($lines), array_sum(array_map(static fn (ReceiptLine $line): int => $line->amountMinor, $lines)));
    }
}
