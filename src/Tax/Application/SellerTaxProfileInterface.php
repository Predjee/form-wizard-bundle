<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application;

use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;

/**
 * Who sells: the jurisdiction whose rates apply at home, whether the seller charges tax at all (a small-business scheme or
 * an exempt organisation does not) and where else they are registered for tax.
 *
 * @api
 * @experimental
 */
interface SellerTaxProfileInterface
{
    /**
     * The country, and where its taxes differ per state or province the subdivision, the seller is established in.
     */
    public function getJurisdiction(): TaxJurisdiction;

    public function chargesTax(): bool;

    /**
     * The jurisdictions outside the home country where the seller is registered for tax; the regime decides which
     * sales they change.
     *
     * @return list<TaxJurisdiction>
     */
    public function registrations(): array;
}
