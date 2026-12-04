<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Tax;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Yiggle\FormWizardBundle\Form\Application\Pricing\TaxRatePercentagesInterface;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxDecision;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxScheme;

/**
 * @internal
 */
final readonly class SellerTaxRatePercentages implements TaxRatePercentagesInterface
{
    public function __construct(
        private TaxRates $rates,
        private SellerTaxProfileInterface $seller,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    #[\Override]
    public function current(): array
    {
        $country = $this->seller->getCountry();
        $percentages = [];
        foreach ([TaxCategory::Standard, TaxCategory::Reduced, TaxCategory::SecondReduced] as $category) {
            $rate = $this->rates->rateFor($country, $category, $this->clock->now());
            if ($rate !== null) {
                $percentages[$category->value] = new TaxDecision($category, $rate->rateBasisPoints, $country, TaxScheme::Domestic)->getPercentage();
            }
        }
        $percentages[TaxCategory::Zero->value] = '0';

        return $percentages;
    }
}
