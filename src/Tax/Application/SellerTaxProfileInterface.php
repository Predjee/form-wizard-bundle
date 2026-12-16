<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application;

use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;

/**
 * Whether the seller charges tax at all: a small-business scheme or an exempt organisation does not.
 *
 * @api
 */
interface SellerTaxProfileInterface
{
    /**
     * With the subdivision where the country's taxes differ per state or province.
     */
    public function getJurisdiction(): TaxJurisdiction;

    public function chargesTax(): bool;

    /**
     * Outside the home country; the regime decides which sales they change.
     *
     * @return list<TaxJurisdiction>
     */
    public function registrations(): array;
}
