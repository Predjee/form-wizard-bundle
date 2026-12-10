<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Yiggle\Hive\Form\Application\Pricing\TaxRatePercentagesInterface;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;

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
        $country = $this->seller->getJurisdiction()->country;
        $percentages = [];
        foreach ([TaxCategory::Standard, TaxCategory::Reduced, TaxCategory::SecondReduced] as $category) {
            $rate = $this->rates->rateFor($country, $category, $this->clock->now());
            if ($rate !== null) {
                $percentages[$category->value] = new TaxDecision($category, $rate->ratePpm, TaxJurisdiction::country($country), TaxScheme::Origin)->getPercentage();
            }
        }
        $percentages[TaxCategory::Zero->value] = '0';

        return $percentages;
    }
}
