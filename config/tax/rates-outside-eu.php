<?php

declare(strict_types=1);

/*
 * VAT rates of the countries outside the EU a seller can be registered in for digital services to their consumers,
 * in the same shape as rates.php. Switzerland's `reduced` is its special rate for accommodation, `reduced_2` its
 * reduced rate.
 *
 * Sources: HM Revenue & Customs, "VAT rates on different goods and services"; Norwegian Tax Administration
 * (Skatteetaten), "VAT rates"; Swiss Federal Tax Administration (ESTV), "VAT rates in Switzerland".
 */

return [
    'CH' => [
        'standard' => [
            [
                'since' => '2018-01-01',
                'rate' => 770,
            ],
            [
                'since' => '2024-01-01',
                'rate' => 810,
            ],
        ],
        'reduced' => [
            [
                'since' => '2018-01-01',
                'rate' => 370,
            ],
            [
                'since' => '2024-01-01',
                'rate' => 380,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2018-01-01',
                'rate' => 250,
            ],
            [
                'since' => '2024-01-01',
                'rate' => 260,
            ],
        ],
    ],
    'GB' => [
        'standard' => [
            [
                'since' => '2011-01-04',
                'rate' => 2000,
            ],
        ],
        'reduced' => [
            [
                'since' => '2000-01-01',
                'rate' => 500,
            ],
        ],
    ],
    'NO' => [
        'standard' => [
            [
                'since' => '2005-01-01',
                'rate' => 2500,
            ],
        ],
        'reduced' => [
            [
                'since' => '2012-01-01',
                'rate' => 1500,
            ],
        ],
        'reduced_2' => [
            [
                'since' => '2018-01-01',
                'rate' => 1200,
            ],
        ],
    ],
];
