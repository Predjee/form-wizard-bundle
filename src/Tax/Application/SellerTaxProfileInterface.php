<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application;

use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;

/**
 * Who sells: the country whose rates apply at home, whether the seller charges tax at all (a small-business scheme or
 * an exempt organisation does not) and where else they are registered for tax.
 *
 * @api
 */
interface SellerTaxProfileInterface
{
    /**
     * ISO 3166 alpha-2 code.
     */
    public function getCountry(): string;

    public function chargesTax(): bool;

    /**
     * The jurisdictions outside the home country where the seller is registered for tax; the regime decides which
     * sales they change.
     *
     * @return list<TaxJurisdiction>
     */
    public function registrations(): array;
}
