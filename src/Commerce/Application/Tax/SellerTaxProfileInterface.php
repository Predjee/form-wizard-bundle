<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Tax;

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

    /**
     * Above the EU threshold of EUR 10,000 a year in goods sent and digital services to consumers in other EU
     * countries, or registered for OSS: those consumers then pay their own country's VAT.
     */
    public function isAboveEuThreshold(): bool;

    /**
     * The countries outside the EU where the seller is registered for VAT, as ISO 3166 alpha-2 codes: their consumers
     * of digital services pay that country's VAT.
     *
     * @return list<string>
     */
    public function registeredOutsideEu(): array;
}
