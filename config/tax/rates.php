<?php

declare(strict_types=1);

/*
 * VAT rates per EU member state (ISO 3166 alpha-2) and category, in basis points (2100 is 21%), each from a date on.
 * `reduced` is a country's higher reduced rate, `reduced_2` its lower one; `zero` and `exempt` need no rate.
 * A date of 2000-01-01 means the rate was in force before the bundle tracked it. Bundle releases keep this current;
 * administrators add their own entries in the shop settings (ADR 021).
 *
 * Source: European Commission, Taxes in Europe Database (TEDB), "VAT rates applied in the Member States".
 */

return [
    'AT' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 2000,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 1300,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2000-01-01',
                'rate' => 1000,
            ],
        ],
    ],
    'BE' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 2100,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 1200,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2000-01-01',
                'rate' => 600,
            ],
        ],
    ],
    'BG' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 2000,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 900,
            ],
        ],
    ],
    'CY' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 1900,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 900,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2000-01-01',
                'rate' => 500,
            ],
        ],
    ],
    'CZ' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 2100,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 1500,
            ],
            [
                'since' => '2024-01-01',
                'rate' => 1200,
            ],
        ],
    ],
    'DE' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 1900,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 700,
            ],
        ],
    ],
    'DK' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 2500,
            ],
        ],
    ],
    'EE' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 2000,
            ],
            [
                'since' => '2024-01-01',
                'rate' => 2200,
            ],
            [
                'since' => '2025-07-01',
                'rate' => 2400,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 900,
            ],
            [
                'since' => '2025-01-01',
                'rate' => 1300,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2025-01-01',
                'rate' => 900,
            ],
        ],
    ],
    'ES' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 2100,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 1000,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2000-01-01',
                'rate' => 400,
            ],
        ],
    ],
    'FI' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 2400,
            ],
            [
                'since' => '2024-09-01',
                'rate' => 2550,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 1400,
            ],
            [
                'since' => '2026-01-01',
                'rate' => 1350,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2000-01-01',
                'rate' => 1000,
            ],
        ],
    ],
    'FR' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 2000,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 1000,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2000-01-01',
                'rate' => 550,
            ],
        ],
    ],
    'GR' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 2400,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 1300,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2000-01-01',
                'rate' => 600,
            ],
        ],
    ],
    'HR' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 2500,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 1300,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2000-01-01',
                'rate' => 500,
            ],
        ],
    ],
    'HU' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 2700,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 1800,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2000-01-01',
                'rate' => 500,
            ],
        ],
    ],
    'IE' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 2300,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 1350,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2000-01-01',
                'rate' => 900,
            ],
        ],
    ],
    'IT' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 2200,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 1000,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2000-01-01',
                'rate' => 500,
            ],
        ],
    ],
    'LT' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 2100,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 900,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2000-01-01',
                'rate' => 500,
            ],
        ],
    ],
    'LU' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 1700,
            ],
            [
                'since' => '2023-01-01',
                'rate' => 1600,
            ],
            [
                'since' => '2024-01-01',
                'rate' => 1700,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 800,
            ],
            [
                'since' => '2023-01-01',
                'rate' => 700,
            ],
            [
                'since' => '2024-01-01',
                'rate' => 800,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2000-01-01',
                'rate' => 300,
            ],
        ],
    ],
    'LV' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 2100,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 1200,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2000-01-01',
                'rate' => 500,
            ],
        ],
    ],
    'MT' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 1800,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 700,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2000-01-01',
                'rate' => 500,
            ],
        ],
    ],
    'NL' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 1900,
            ],
            [
                'since' => '2012-10-01',
                'rate' => 2100,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 600,
            ],
            [
                'since' => '2019-01-01',
                'rate' => 900,
            ],
        ],
    ],
    'PL' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 2300,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 800,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2000-01-01',
                'rate' => 500,
            ],
        ],
    ],
    'PT' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 2300,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 1300,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2000-01-01',
                'rate' => 600,
            ],
        ],
    ],
    'RO' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 1900,
            ],
            [
                'since' => '2025-08-01',
                'rate' => 2100,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 900,
            ],
            [
                'since' => '2025-08-01',
                'rate' => 1100,
            ],
        ],
    ],
    'SE' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 2500,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 1200,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2000-01-01',
                'rate' => 600,
            ],
        ],
    ],
    'SI' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 2200,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 950,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2000-01-01',
                'rate' => 500,
            ],
        ],
    ],
    'SK' => [
        'standard' => [
            [
                'since' => '2000-01-01',
                'rate' => 2000,
            ],
            [
                'since' => '2025-01-01',
                'rate' => 2300,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 1000,
            ],
            [
                'since' => '2025-01-01',
                'rate' => 1900,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2000-01-01',
                'rate' => 500,
            ],
        ],
    ],
];
