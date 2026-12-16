<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Receipt;

use Yiggle\Hive\Shared\Domain\Tax\TaxBreakdownRow;

/**
 * @internal
 */
interface ReceiptInterface
{
    public function getTotalMinor(): int;

    /**
     * @return ReceiptLine[]
     */
    public function getLines(): array;

    /**
     * @return ReceiptLine[]
     */
    public function getUngroupedLines(): array;

    /**
     * @return ReceiptGroup[]
     */
    public function getGroupedLines(): array;

    public function isEmpty(): bool;

    public function getCurrency(): string;

    public function hasVat(): bool;

    /**
     * @return list<TaxBreakdownRow>
     */
    public function getVatBreakdown(): array;

    /**
     * Tax the prices include, and an exemption.
     *
     * @return list<TaxBreakdownRow>
     */
    public function getTaxIncludedRows(): array;

    public function notesReverseCharge(): bool;

    public function getVatMinor(): int;

    public function getSubtotalMinor(): int;

    /**
     * One regime decides every line of a sale.
     */
    public function getTaxName(): string;

    /**
     * It decides how the receipt shows tax.
     */
    public function getBuyer(): BuyerKind;
}
