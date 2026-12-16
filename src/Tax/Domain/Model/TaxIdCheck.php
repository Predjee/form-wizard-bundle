<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Domain\Model;

/**
 * Not checked means the register could not answer when the order was placed.
 *
 * @api
 */
enum TaxIdCheck: string
{
    case NotGiven = 'not_given';
    case FormatOnly = 'format_only';
    case Verified = 'verified';
    case NotRegistered = 'not_registered';
    case Unavailable = 'unavailable';

    /**
     * For example to reverse charge.
     */
    public function counts(): bool
    {
        return $this === self::FormatOnly || $this === self::Verified;
    }
}
