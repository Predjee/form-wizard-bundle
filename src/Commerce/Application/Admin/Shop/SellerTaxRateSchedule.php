<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Admin\Shop;

use Psr\Clock\ClockInterface;
use Yiggle\Hive\Commerce\Application\Tax\ScheduledTaxRate;
use Yiggle\Hive\Commerce\Application\Tax\TaxRates;
use Yiggle\Hive\Commerce\Domain\Shop\TaxRatePercentage;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

/**
 * The VAT rates of a country as the shop settings show them (ADR 021): per category the rate in force today and the
 * changes to come, each with who set it. Only an administrator's entry that has not taken effect can be removed.
 *
 * @internal
 *
 * @phpstan-type TaxRateRow array{id: int|null, rate: string, since: string, setByYou: bool, removable: bool}
 * @phpstan-type CategoryRates array{category: string, current: TaxRateRow|null, upcoming: list<TaxRateRow>}
 * @phpstan-type RateType array{category: string, suggestion: string|null}
 */
final readonly class SellerTaxRateSchedule
{
    public const array CATEGORIES = [TaxCategory::Standard, TaxCategory::Reduced, TaxCategory::SecondReduced];

    public function __construct(
        private TaxRates $rates,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Every category an administrator can add a rate for (ADR 026), with the rate that applies today as the
     * suggestion: the bundled one, or the administrator's own once it took effect.
     *
     * @return list<RateType>
     */
    public function types(string $country): array
    {
        $today = $this->clock->now();

        return array_map(fn (TaxCategory $category): array => [
            'category' => $category->value,
            'suggestion' => ($rate = $this->rates->rateFor($country, $category, $today)) === null
                ? null
                : TaxRatePercentage::fromBasisPoints($rate->rateBasisPoints),
        ], self::CATEGORIES);
    }

    /**
     * @return list<CategoryRates> only the categories the country has a rate for
     */
    public function of(string $country): array
    {
        // The admin screen reads right after a change was flushed, so the cached schedule may be outdated.
        $this->rates->reset();
        $today = $this->clock->now()->setTime(0, 0);

        $categories = [];
        foreach (self::CATEGORIES as $category) {
            $current = null;
            $upcoming = [];
            foreach (self::applying($this->rates->schedule($country, $category)) as $rate) {
                if ($rate->since <= $today) {
                    $current = $rate;
                } else {
                    $upcoming[] = self::row($rate, true);
                }
            }
            if ($current === null && $upcoming === []) {
                continue;
            }

            $categories[] = [
                'category' => $category->value,
                'current' => $current === null ? null : self::row($current, false),
                'upcoming' => $upcoming,
            ];
        }

        return $categories;
    }

    /**
     * One rate per start date: the one that applies on that date.
     *
     * @param list<ScheduledTaxRate> $schedule
     *
     * @return list<ScheduledTaxRate>
     */
    public static function applying(array $schedule): array
    {
        $byDate = [];
        foreach ($schedule as $rate) {
            $byDate[$rate->since->format('Y-m-d')] = $rate;
        }

        return array_values($byDate);
    }

    /**
     * @return TaxRateRow
     */
    private static function row(ScheduledTaxRate $rate, bool $upcoming): array
    {
        return [
            'id' => $rate->entryId,
            'rate' => TaxRatePercentage::fromBasisPoints($rate->rateBasisPoints),
            'since' => $rate->since->format('Y-m-d'),
            'setByYou' => $rate->setByAdministrator,
            'removable' => $upcoming && $rate->setByAdministrator && $rate->entryId !== null,
        ];
    }
}
