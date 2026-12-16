<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime;

use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Tax\Domain\Model\TaxAddress;

/**
 * The regime of the seller's country decides every line of a sale at once, so a regime backed by an external tax
 * service makes one call per sale. Register one with `#[AsTaxRegime('alias')]`; called on the server only, with
 * validated input.
 *
 * @api
 */
interface TaxRegimeInterface
{
    public function supports(TaxJurisdiction $seller): bool;

    public function quote(TaxTransaction $transaction): TaxQuote;

    /**
     * Null when it is no tax id this regime knows. Asked while the visitor fills in the form and again when the tax is
     * decided, then with the customer's address.
     */
    public function checkTaxId(string $taxId, SupplyKind $sold, ?TaxAddress $customer): ?CheckedTaxId;

    /**
     * If so, a form selling it to businesses needs a tax id question; otherwise the id only goes on the invoice.
     */
    public function taxIdChangesTax(SupplyKind $sold): bool;

    /**
     * If so, the shop settings ask for it.
     */
    public function taxesPerRegion(): bool;
}
