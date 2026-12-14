<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Receipt;

use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;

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
     * Amounts per tax decision, in minor units.
     *
     * @return list<array{rate: TaxDecision, net: int, vat: int, gross: int}>
     */
    public function getVatBreakdown(): array;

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
