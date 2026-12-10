<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime;

use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;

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
}
