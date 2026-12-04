<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Pricing;

/**
 * @internal Core default while commerce is disabled.
 */
final readonly class NoTaxRatePercentages implements TaxRatePercentagesInterface
{
    #[\Override]
    public function current(): array
    {
        return [];
    }
}
