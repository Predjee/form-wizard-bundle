<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Domain\Model;

/**
 * Taxes digital services to its consumers and its rates ship with the bundle, so a seller registered there can charge
 * its VAT.
 *
 * @internal
 */
enum NonEuVatCountry: string
{
    case Norway = 'NO';
    case Switzerland = 'CH';
    case UnitedKingdom = 'GB';

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_map(static fn (self $country): string => $country->value, self::cases());
    }
}
