<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Tax;

use Symfony\Contracts\Service\ResetInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\TaxRateEntryRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;

/**
 * The bundled rates and the rates administrators added, as one schedule per country and category (ADR 021): the
 * rate with the latest start date on or before the date applies, an administrator's on a tie.
 *
 * @internal
 *
 * @phpstan-type BundledRates array<string, array<string, list<array{since: string, rate: int}>>>
 */
final class TaxRates implements ResetInterface
{
    public const string BUNDLED_SOURCE = 'European Commission, Taxes in Europe Database';

    public const string ADMINISTRATOR_SOURCE = 'administrator';

    private const string BUNDLED_FILE = __DIR__ . '/../../../../config/tax/rates.php';

    /**
     * @var array<string, list<ScheduledTaxRate>>|null
     */
    private ?array $schedules = null;

    /**
     * @param BundledRates|null $bundled null reads the data shipped with the bundle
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
        foreach ($this->bundled ?? self::bundledRates() as $country => $categories) {
            foreach ($categories as $category => $rates) {
                foreach ($rates as $rate) {
                    $schedules[$country . '|' . $category][] = new ScheduledTaxRate($rate['rate'], new \DateTimeImmutable($rate['since']), self::BUNDLED_SOURCE);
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
    private static function bundledRates(): array
    {
        return require self::BUNDLED_FILE;
    }
}
