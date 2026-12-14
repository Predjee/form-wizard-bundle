<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Domain\Tax;

/**
 * What a row of a tax breakdown is, which decides how it is named and who is told about it.
 *
 * @internal
 */
enum TaxRowKind: string
{
    case Rate = 'rate';
    case ForeignRate = 'foreign_rate';
    case ReverseCharge = 'reverse_charge';
    case ZeroRated = 'zero_rated';
    case Exempt = 'exempt';

    public static function of(TaxScheme $scheme): self
    {
        return match ($scheme) {
            TaxScheme::Origin => self::Rate,
            TaxScheme::Destination => self::ForeignRate,
            TaxScheme::ReverseCharge => self::ReverseCharge,
            TaxScheme::ZeroRated => self::ZeroRated,
            TaxScheme::Exempt => self::Exempt,
        };
    }

    /**
     * A consumer is told the tax a price includes and that it is exempt; a 0% rate or a reverse charge adds nothing.
     */
    public function showsToConsumer(int $taxMinor): bool
    {
        return match ($this) {
            self::Rate, self::ForeignRate => $taxMinor !== 0,
            self::Exempt => true,
            self::ReverseCharge, self::ZeroRated => false,
        };
    }
}
