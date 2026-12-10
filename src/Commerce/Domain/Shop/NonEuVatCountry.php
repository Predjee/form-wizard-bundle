<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Domain\Shop;

/**
 * A country outside the EU that taxes digital services to its consumers and whose rates the bundle ships, so a
 * seller registered there can charge its VAT.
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
