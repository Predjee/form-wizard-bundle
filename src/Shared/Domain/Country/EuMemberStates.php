<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Shared\Domain\Country;

/**
 * The member states of the European Union as ISO 3166 alpha-2 codes (Greece is `GR` here, `EL` only in VAT numbers).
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
