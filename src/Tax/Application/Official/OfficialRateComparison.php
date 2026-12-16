<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Official;

use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Tax\Application\TaxRates;
use Yiggle\Hive\Tax\Domain\Model\TaxRateFinding;
use Yiggle\Hive\Tax\Domain\Model\TaxRateFindingKind;

/**
 * The standard rate is compared exactly. A reduced rate must be one of the official reduced rates, because the official
 * source lists them per kind of product, not as a first and second reduced rate.
 *
 * @internal
 */
final readonly class OfficialRateComparison
{
    /**
     * Reduced rates for a region or a while only, never for a country's products in general.
     */
    private const array NOT_GENERAL = ['REGION', 'TEMPORARY', 'PARKING', 'SUPER_TEMPORARY', 'NEW_PARKING_RATE'];

    public function __construct(
        private TaxRates $rates,
    ) {
    }

    /**
     * @param list<OfficialTaxRate> $official
     *
     * @return list<TaxRateFinding>
     */
    public function findings(array $official, \DateTimeImmutable $today): array
    {
        $today = $today->setTime(0, 0);
        $byCountry = [];
        foreach ($official as $rate) {
            $byCountry[$rate->country][] = $rate;
        }

        $findings = [];
        foreach ($byCountry as $country => $rates) {
            array_push($findings, ...$this->standard((string) $country, $rates, $today), ...$this->reduced((string) $country, $rates, $today));
        }

        return $findings;
    }

    /**
     * @param list<OfficialTaxRate> $rates
     *
     * @return list<TaxRateFinding>
     */
    private function standard(string $country, array $rates, \DateTimeImmutable $today): array
    {
        $standard = array_values(array_filter($rates, static fn (OfficialTaxRate $rate): bool => $rate->type === OfficialRateType::Standard));
        $findings = [];
        foreach ($this->days($standard, $today, TaxCategory::Standard, $country) as $day) {
            $applying = self::latestOn($standard, $day);
            if ($applying === []) {
                continue;
            }
            $values = array_values(array_unique(array_map(static fn (OfficialTaxRate $rate): int => $rate->rateBasisPoints, $applying)));
            $shop = $this->rates->rateFor($country, TaxCategory::Standard, $day)?->basisPoints();
            if (\count($values) > 1) {
                $findings[] = new TaxRateFinding($country, TaxCategory::Standard, TaxRateFindingKind::StandardAmbiguous, $day, self::sorted($values), $shop, $today);
            } elseif ($values[0] !== $shop) {
                $findings[] = new TaxRateFinding($country, TaxCategory::Standard, TaxRateFindingKind::StandardDiffers, $day, $values, $shop, $today);
            }
        }

        return self::firstPerSituation($findings);
    }

    /**
     * @param list<OfficialTaxRate> $rates
     *
     * @return list<TaxRateFinding>
     */
    private function reduced(string $country, array $rates, \DateTimeImmutable $today): array
    {
        $reduced = array_values(array_filter(
            $rates,
            static fn (OfficialTaxRate $rate): bool => $rate->type === OfficialRateType::Reduced && ! \in_array($rate->category, self::NOT_GENERAL, true),
        ));
        $findings = [];
        foreach ([TaxCategory::Reduced, TaxCategory::SecondReduced] as $category) {
            foreach ($this->days($reduced, $today, $category, $country) as $day) {
                $shop = $this->rates->rateFor($country, $category, $day)?->basisPoints();
                $values = array_values(array_unique(array_map(static fn (OfficialTaxRate $rate): int => $rate->rateBasisPoints, self::latestOn($reduced, $day))));
                if ($shop !== null && $values !== [] && ! \in_array($shop, $values, true)) {
                    $findings[] = new TaxRateFinding($country, $category, TaxRateFindingKind::ReducedNotOfficial, $day, self::sorted($values), $shop, $today);
                }
            }
        }

        return self::firstPerSituation($findings);
    }

    /**
     * @param list<OfficialTaxRate> $official
     * @return list<\DateTimeImmutable>
     */
    private function days(array $official, \DateTimeImmutable $today, TaxCategory $category, string $country): array
    {
        $days = [
            $today->format('Y-m-d') => $today,
        ];
        foreach ($official as $rate) {
            if ($rate->since > $today) {
                $days[$rate->since->format('Y-m-d')] = $rate->since->setTime(0, 0);
            }
        }
        foreach ($this->rates->schedule($country, $category) as $rate) {
            if ($rate->since > $today) {
                $days[$rate->since->format('Y-m-d')] = $rate->since;
            }
        }
        ksort($days);

        return array_values($days);
    }

    /**
     * Per kind of product, the ones with the latest start on or before it.
     *
     * @param list<OfficialTaxRate> $rates
     * @return list<OfficialTaxRate>
     */
    private static function latestOn(array $rates, \DateTimeImmutable $day): array
    {
        $latest = [];
        foreach ($rates as $rate) {
            if ($rate->since > $day) {
                continue;
            }
            $key = $rate->type->value . '|' . ($rate->category ?? '');
            $current = $latest[$key][0] ?? null;
            if ($current === null || $rate->since > $current->since) {
                $latest[$key] = [$rate];
            } elseif ($rate->since === $current->since) {
                $latest[$key][] = $rate;
            }
        }

        return array_merge(...array_values($latest));
    }

    /**
     * A difference that lasts until a change is said once, on its first day.
     *
     * @param list<TaxRateFinding> $findings
     * @return list<TaxRateFinding>
     */
    private static function firstPerSituation(array $findings): array
    {
        $first = [];
        foreach ($findings as $finding) {
            $key = implode('|', [$finding->getCategory()->value, $finding->getKind()->value, implode(',', $finding->getOfficialRates()), $finding->getShopRateBasisPoints() ?? '']);
            $first[$key] ??= $finding;
        }

        return array_values($first);
    }

    /**
     * @param list<int> $values
     *
     * @return list<int>
     */
    private static function sorted(array $values): array
    {
        sort($values);

        return $values;
    }
}
