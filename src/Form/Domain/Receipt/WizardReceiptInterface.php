<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Receipt;

use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxDecision;

/**
 * @internal
 */
interface WizardReceiptInterface
{
    public function getTotalCents(): int;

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
     * Amounts per tax decision, in cents.
     *
     * @return list<array{rate: TaxDecision, net: int, vat: int, gross: int}>
     */
    public function getVatBreakdown(): array;

    public function getVatCents(): int;

    /**
     * The total without VAT.
     */
    public function getSubtotalCents(): int;
}
