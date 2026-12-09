<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Tax\Official;

use Psr\Clock\ClockInterface;
use Yiggle\Hive\Commerce\Application\Tax\SellerTaxProfileInterface;
use Yiggle\Hive\Commerce\Application\Tax\TaxRates;
use Yiggle\Hive\Commerce\Domain\Model\TaxRateFinding;
use Yiggle\Hive\Commerce\Domain\Model\TaxRateFindingKind;
use Yiggle\Hive\Commerce\Domain\Repository\TaxRateFindingRepositoryInterface;
use Yiggle\Hive\Commerce\Domain\Shop\TaxRatePercentage;

/**
 * The findings of the last check that concern this shop: those of the seller's own country, and of every other
 * member state once the seller charges consumers there their own rates (above the EU threshold). A finding a rate
 * added since then settles is left out.
 *
 * @internal
 *
 * @phpstan-type FindingRow array{id: int|null, country: string, category: string, kind: string, appliesOn: string, startsOn: string, official: list<string>, yours: string|null, canBeAdded: bool}
 */
final readonly class ShopTaxRateFindings
{
    public function __construct(
        private TaxRateFindingRepositoryInterface $findings,
        private SellerTaxProfileInterface $seller,
        private TaxRates $rates,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return list<TaxRateFinding>
     */
    public function open(): array
    {
        if (! $this->seller->chargesVat()) {
            return [];
        }
        $country = $this->seller->getCountry();
        $abroad = $this->seller->isAboveEuThreshold();
        $this->rates->reset();
        $today = $this->clock->now()->setTime(0, 0);

        return array_values(array_filter(
            $this->findings->findAll(),
            fn (TaxRateFinding $finding): bool => ($finding->getCountry() === $country || $abroad) && ! $this->settled($finding, $today),
        ));
    }

    /**
     * The open findings as the shop settings show them, rates as percentages.
     *
     * @return list<FindingRow>
     */
    public function rows(): array
    {
        return array_map(fn (TaxRateFinding $finding): array => [
            'id' => $finding->getId(),
            'country' => $finding->getCountry(),
            'category' => $finding->getCategory()->value,
            'kind' => $finding->getKind()->value,
            'appliesOn' => $finding->getAppliesOn()->format('Y-m-d'),
            'startsOn' => $this->startOf($finding)->format('Y-m-d'),
            'official' => array_map(TaxRatePercentage::fromBasisPoints(...), $finding->getOfficialRates()),
            'yours' => $finding->getShopRateBasisPoints() === null ? null : TaxRatePercentage::fromBasisPoints($finding->getShopRateBasisPoints()),
            'canBeAdded' => $finding->canBeAdded(),
        ], $this->open());
    }

    /**
     * The day a rate taken over from this finding starts: the day it applies, or today for one already in force.
     */
    public function startOf(TaxRateFinding $finding): \DateTimeImmutable
    {
        $today = $this->clock->now()->setTime(0, 0);

        return max($finding->getAppliesOn(), $today);
    }

    private function settled(TaxRateFinding $finding, \DateTimeImmutable $today): bool
    {
        $charged = $this->rates->rateFor($finding->getCountry(), $finding->getCategory(), max($finding->getAppliesOn(), $today))?->rateBasisPoints;

        return match ($finding->getKind()) {
            TaxRateFindingKind::StandardDiffers, TaxRateFindingKind::ReducedNotOfficial => \in_array($charged, $finding->getOfficialRates(), true),
            TaxRateFindingKind::StandardAmbiguous => false,
        };
    }
}
