<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Domain\Tax;

/**
 * Why a line carries the tax it carries, in terms every tax regime can use.
 *
 * @api
 */
enum TaxScheme: string
{
    /**
     * The seller's own jurisdiction and rate.
     */
    case Origin = 'origin';

    /**
     * The customer's jurisdiction and rate, where the seller is liable for it.
     */
    case Destination = 'destination';

    /**
     * The customer accounts for the tax themselves.
     */
    case ReverseCharge = 'reverse_charge';

    /**
     * Taxable at 0%, such as an export.
     */
    case ZeroRated = 'zero_rated';

    /**
     * No tax: an exempt price, or a seller who does not charge tax.
     */
    case Exempt = 'exempt';

    /**
     * Whether the rate is another jurisdiction's than the seller's, so a tax line names it.
     */
    public function namesJurisdiction(): bool
    {
        return $this === self::Destination;
    }
}
