<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Tax;

use Symfony\Contracts\Service\ResetInterface;
use Yiggle\Hive\Commerce\Domain\Repository\TaxRateEntryRepositoryInterface;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

/**
 * The bundled rates and the rates administrators added, as one schedule per country and category: the
 * rate with the latest start date on or before the date applies, an administrator's on a tie.
 *
 * @internal
 *
 * @phpstan-type BundledRates array<string, array<string, list<array{since: string, rate: int}>>>
 */
final class TaxRates implements ResetInterface
{
    public const string BUNDLED_SOURCE = 'European Commission, Taxes in Europe Database';

    public const string OUTSIDE_EU_SOURCE = 'HM Revenue & Customs, Norwegian Tax Administration, Swiss Federal Tax Administration';

    public const string ADMINISTRATOR_SOURCE = 'administrator';

    private const string BUNDLED_FILE = __DIR__ . '/../../../../config/tax/rates.php';

    private const string OUTSIDE_EU_FILE = __DIR__ . '/../../../../config/tax/rates-outside-eu.php';

    /**
     * @var array<string, list<ScheduledTaxRate>>|null
     */
    private ?array $schedules = null;

    /**
     * @param BundledRates|null $bundled null reads the data shipped with the bundle, for the EU and outside it
     */
    public function __construct(
        private readonly ?TaxRateEntryRepositoryInterface $entries = null,
        private readonly ?array $bundled = null,
    ) {
    }

    public function rateFor(string $country, TaxCategory $category, \DateTimeImmutable $date): ?ScheduledTaxRate
    {
        $day = $date->setTime(0, 0);
        $applies = null;
        foreach ($this->schedules()[$country . '|' . $category->value] ?? [] as $rate) {
            if ($rate->since <= $day) {
                $applies = $rate;
            }
        }

        return $applies;
    }

    /**
     * Every rate of a country and category, oldest first; on the same start date the one that applies comes last.
     *
     * @return list<ScheduledTaxRate>
     */
    public function schedule(string $country, TaxCategory $category): array
    {
        return $this->schedules()[$country . '|' . $category->value] ?? [];
    }

    /**
     * A Messenger worker lives long; it reads administrators' entries again for every message.
     */
    #[\Override]
    public function reset(): void
    {
        $this->schedules = null;
    }

    /**
     * @return array<string, list<ScheduledTaxRate>> sorted by start date, administrators' entries after bundled ones
     */
    private function schedules(): array
    {
        if ($this->schedules !== null) {
            return $this->schedules;
        }

        $schedules = [];
        $bundled = $this->bundled === null
            ? [
                self::BUNDLED_SOURCE => self::read(self::BUNDLED_FILE),
                self::OUTSIDE_EU_SOURCE => self::read(self::OUTSIDE_EU_FILE),
            ]
            : [
                self::BUNDLED_SOURCE => $this->bundled,
            ];
        foreach ($bundled as $source => $countries) {
            foreach ($countries as $country => $categories) {
                foreach ($categories as $category => $rates) {
                    foreach ($rates as $rate) {
                        $schedules[$country . '|' . $category][] = new ScheduledTaxRate($rate['rate'], new \DateTimeImmutable($rate['since']), $source);
                    }
                }
            }
        }
        foreach ($this->entries?->findAll() ?? [] as $entry) {
            $schedules[$entry->getCountry() . '|' . $entry->getCategory()->value][] = new ScheduledTaxRate(
                $entry->getRateBasisPoints(),
                $entry->getValidFrom(),
                self::ADMINISTRATOR_SOURCE,
                true,
                $entry->getId(),
            );
        }
        foreach ($schedules as &$rates) {
            usort($rates, static fn (ScheduledTaxRate $a, ScheduledTaxRate $b): int => [$a->since, $a->setByAdministrator] <=> [$b->since, $b->setByAdministrator]);
        }

        return $this->schedules = $schedules;
    }

    /**
     * @return BundledRates
     */
    private static function read(string $file): array
    {
        return require $file;
    }
}
