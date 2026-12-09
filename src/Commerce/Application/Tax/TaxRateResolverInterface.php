<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Tax;

use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;

/**
 * Decides the VAT on one price. The default reads the bundled rates and the rates an administrator added (ADR 021);
 * replace it when other rules apply. Called on the server only, with input that passed validation.
 *
 * @api
 */
interface TaxRateResolverInterface
{
    public function decide(TaxQuestion $question): TaxDecision;
}
