<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime;

use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Tax\Domain\Model\TaxAddress;

/**
 * The tax rules of the countries it supports. The regime of the seller's country decides every line of a sale at
 * once, so a regime backed by an external tax service makes one call per sale. Register one with
 * `#[AsTaxRegime('alias')]`; called on the server only, with input that passed validation.
 *
 * @api
 */
interface TaxRegimeInterface
{
    public function supports(TaxJurisdiction $seller): bool;

    /**
     * A decision for every line of the transaction, under the line's key.
     */
    public function quote(TaxTransaction $transaction): TaxQuote;

    /**
     * A customer's tax id, written as the tax office writes it and checked as far as this regime and the shop's
     * settings go, or null when it is no tax id this regime knows. Asked while the visitor fills in the form and once
     * more when the tax is decided, with the customer's address once it is known.
     */
    public function checkTaxId(string $taxId, SupplyKind $sold, ?TaxAddress $customer): ?CheckedTaxId;

    /**
     * Whether a business customer's tax id can change the tax on what is sold, so a form selling it to businesses
     * needs a tax id question; otherwise the id only goes on the invoice.
     */
    public function taxIdChangesTax(SupplyKind $sold): bool;

    /**
     * Whether a seller's tax depends on their state or province, so the shop settings ask for it.
     */
    public function taxesPerRegion(): bool;
}
