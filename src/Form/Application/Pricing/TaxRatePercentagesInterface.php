<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Pricing;

/**
 * The seller's current rate per VAT category, so the admin can show "Standard VAT (21%)". Commerce answers it; the
 * core's default knows no rates.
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
