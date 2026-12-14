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

    /**
     * ISO 4217 code of the amounts.
     */
    public function getCurrency(): string;

    public function hasVat(): bool;

    /**
     * The amounts per rate, scheme, jurisdiction and tax name.
     *
     * @return list<TaxBreakdownRow>
     */
    public function getVatBreakdown(): array;

    /**
     * The rows a consumer is told about under the total: tax the prices include, and an exemption.
     *
     * @return list<TaxBreakdownRow>
     */
    public function getTaxIncludedRows(): array;

    /**
     * Whether the customer accounts for the tax of a row themselves.
     */
    public function notesReverseCharge(): bool;

    public function getVatMinor(): int;

    /**
     * The total without VAT.
     */
    public function getSubtotalMinor(): int;

    /**
     * The regime's name of the tax on this receipt (`vat`, `tax`); one regime decides every line of a sale.
     */
    public function getTaxName(): string;

    /**
     * Whether the receipt is for a consumer or a business, which decides how it shows tax.
     */
    public function getBuyer(): BuyerKind;
}
