<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Domain\Model;

/**
 * How far a customer's tax id was checked: none given, its format only, confirmed by the tax office's register, not
 * known to that register, or not checked because the register could not answer when the order was placed.
 *
 * @api
 * @experimental
 */
enum TaxIdCheck: string
{
    case NotGiven = 'not_given';
    case FormatOnly = 'format_only';
    case Verified = 'verified';
    case NotRegistered = 'not_registered';
    case Unavailable = 'unavailable';

    /**
     * Whether a regime may rely on the number, for example to reverse charge.
     */
    public function counts(): bool
    {
        return $this === self::FormatOnly || $this === self::Verified;
    }
}
