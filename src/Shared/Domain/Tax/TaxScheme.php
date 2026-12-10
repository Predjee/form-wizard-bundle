<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Domain\Tax;

/**
 * Why a line carries the VAT it carries.
 *
 * @api
 */
enum TaxScheme: string
{
    /** The seller's own country and rate. */
    case Domestic = 'domestic';

    /** A consumer in another EU country, at that country's rate. */
    case OtherEuCountry = 'other_eu_country';

    /** A business with a valid VAT number in another EU country accounts for the VAT itself. */
    case ReverseCharge = 'reverse_charge';

    /** No VAT: an exempt price, or a seller who does not charge VAT. */
    case Exempt = 'exempt';

    /** A customer outside the EU. */
    case OutsideEu = 'outside_eu';

    /** A consumer outside the EU in a country where the seller is registered for VAT, at that country's rate. */
    case RegisteredOutsideEu = 'registered_non_eu';

    /**
     * Whether the rate is another country's than the seller's, so a VAT line names that country.
     */
    public function namesCountry(): bool
    {
        return $this === self::OtherEuCountry || $this === self::RegisteredOutsideEu;
    }
}
