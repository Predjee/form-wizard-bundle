<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Tax;

/**
 * Who sells: the country whose rates apply at home, and whether the seller charges VAT at all (a small-business
 * scheme or an exempt organisation does not).
 *
 * @api
 */
interface SellerTaxProfileInterface
{
    /**
     * ISO 3166 alpha-2 code.
     */
    public function getCountry(): string;

    public function chargesVat(): bool;
}
