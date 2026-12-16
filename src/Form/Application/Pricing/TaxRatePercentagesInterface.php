<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Pricing;

/**
 * For admin labels such as "Standard rate (21%)". The money contexts answer it; the core's default knows no rates.
 *
 * @internal
 */
interface TaxRatePercentagesInterface
{
    /**
     * @return array<string, string> category value => percentage (`21`, `5.5`), only categories that have a rate
     */
    public function current(): array;
}
