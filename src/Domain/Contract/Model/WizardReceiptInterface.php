<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Contract\Model;

use Yiggle\FormWizardBundle\Domain\Model\ReceiptGroup;
use Yiggle\FormWizardBundle\Domain\Model\ReceiptLine;
use Yiggle\FormWizardBundle\Domain\Model\Vat\VatRate;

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
     * Amounts per VAT rate, in cents.
     *
     * @return list<array{rate: VatRate, net: int, vat: int, gross: int}>
     */
    public function getVatBreakdown(): array;

    public function getVatCents(): int;

    /**
     * The total without VAT.
     */
    public function getSubtotalCents(): int;
}
