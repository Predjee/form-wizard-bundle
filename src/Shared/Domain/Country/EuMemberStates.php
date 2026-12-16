<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Domain\Country;

/**
 * Greece is `GR` here; `EL` only appears in VAT numbers.
 *
 * @internal
 */
final class EuMemberStates
{
    public const array CODES = [
        'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU',
        'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK',
    ];

    private function __construct()
    {
    }

    public static function contains(string $country): bool
    {
        return \in_array($country, self::CODES, true);
    }
}
