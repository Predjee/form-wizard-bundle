<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\Shop;

use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceMode;
use Yiggle\Hive\Ordering\Domain\Model\ShopSettings;
use Yiggle\Hive\Ordering\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Shared\Domain\Country\EuMemberStates;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Tax\Application\Admin\SellerTaxRateSchedule;
use Yiggle\Hive\Tax\Application\Official\ShopTaxRateFindings;
use Yiggle\Hive\Tax\Application\Sales;
use Yiggle\Hive\Tax\Application\ScheduledTaxRate;
use Yiggle\Hive\Tax\Application\TaxRates;
use Yiggle\Hive\Tax\Domain\Model\TaxRatePercentage;

/**
 * What the shop settings still need or an administrator should know: business details an invoice lacks
 * (only while invoices are on, and for a form only when it is paid online and sends invoices), and for a seller charging tax on prices that carry it: a category
 * without a rate in the seller's country, a bundled rate the administrator overrides, a bundled rate change within {@see self::NOTICE_DAYS} days, and for a form that sells to
 * businesses in other EU countries from a seller in the EU, VAT numbers that are not checked in the EU VAT register.
 *
 * @internal
 */
final readonly class ShopSetupCheck
{
    public const int NOTICE_DAYS = 60;

    public function __construct(
        private ShopSettingsRepositoryInterface $settings,
        private TaxRates $rates,
        private ClockInterface $clock,
        #[Autowire(param: 'yiggle_hive.commerce.invoices.enabled')]
        private bool $invoices,
        private ?ShopTaxRateFindings $officialRates = null,
    ) {
    }

    /**
     * @param PaymentSettings|null $form the Payment tab answers of the form the issues are shown for
     * @param Sales|null $sales who that form sells what to, and where
     * @param list<TaxCategory>|null $categories the kinds of VAT that form's prices use; null for every kind
     * @return list<ShopSetupIssue>
     */
    public function issues(?PaymentSettings $form = null, ?Sales $sales = null, ?array $categories = null): array
    {
        $settings = $this->settings->find() ?? new ShopSettings();
        $issues = [];
        $missing = ShopSettingsSummaries::missingDetails($settings);
        if ($this->invoices && $missing !== [] && ($form === null || ($form->getPaymentMode() === PaymentMode::Online && $form->getInvoiceMode() !== InvoiceMode::Off))) {
            $issues[] = ShopSetupIssue::missingDetails($missing);
        }
        if (! $settings->chargesTax() || $categories === []) {
            return $issues;
        }
        $inEu = EuMemberStates::contains($settings->getCountry());
        if ($inEu && $sales !== null && self::sellsToEuBusinesses($sales) && ! $settings->checksVatNumbers()) {
            $issues[] = ShopSetupIssue::vatNumbersUnchecked();
        }
        if ($inEu && $sales !== null && $sales->isAbroad() && $sales->sellsAnyOf(SupplyKind::followingTheThreshold()) && ! $settings->hasAnsweredEuThreshold()) {
            $issues[] = ShopSetupIssue::euThresholdUnanswered();
        }

        $this->rates->reset();
        $today = $this->clock->now()->setTime(0, 0);
        foreach (SellerTaxRateSchedule::CATEGORIES as $category) {
            if ($categories !== null && ! \in_array($category, $categories, true)) {
                continue;
            }
            array_push($issues, ...$this->rateIssues($settings->getCountry(), $category, $today, $categories !== null));
        }
        $differences = \count($this->officialRates?->open() ?? []);
        if ($differences > 0) {
            $issues[] = ShopSetupIssue::officialRatesDiffer($differences);
        }

        return $issues;
    }

    /**
     * A missing rate only counts for a category a form's prices use: not every country has every category.
     *
     * @return list<ShopSetupIssue>
     */
    private function rateIssues(string $country, TaxCategory $category, \DateTimeImmutable $today, bool $usedByForm): array
    {
        $schedule = $this->rates->schedule($country, $category);
        $applying = SellerTaxRateSchedule::applying($schedule);
        $rateOn = static function (\DateTimeImmutable $day) use ($applying): ?ScheduledTaxRate {
            $found = null;
            foreach ($applying as $rate) {
                if ($rate->since <= $day) {
                    $found = $rate;
                }
            }

            return $found;
        };

        $current = $rateOn($today);
        if ($current === null && $usedByForm) {
            return [ShopSetupIssue::rateMissing($category)];
        }

        $issues = [];
        $bundledToday = null;
        foreach ($schedule as $rate) {
            if (! $rate->setByAdministrator && $rate->since <= $today) {
                $bundledToday = $rate;
            }
        }
        if ($current?->setByAdministrator === true && $bundledToday !== null && $bundledToday->ratePpm !== $current->ratePpm) {
            $issues[] = ShopSetupIssue::rateOverridden($category, self::percentage($current), self::percentage($bundledToday));
        }

        $noticeUntil = $today->modify(\sprintf('+%d days', self::NOTICE_DAYS));
        foreach ($schedule as $bundled) {
            if ($bundled->setByAdministrator || $bundled->since <= $today) {
                continue;
            }
            $then = $rateOn($bundled->since);
            if ($then !== null && $then->setByAdministrator && $then->ratePpm !== $bundled->ratePpm) {
                $issues[] = ShopSetupIssue::rateChangeOverridden($category, self::percentage($then), self::percentage($bundled), $bundled->since);
            } elseif ($bundled->since <= $noticeUntil && $current !== null && $current->ratePpm !== $bundled->ratePpm) {
                $issues[] = ShopSetupIssue::rateChangeComing($category, self::percentage($current), self::percentage($bundled), $bundled->since);
            }
        }

        return $issues;
    }

    private static function sellsToEuBusinesses(Sales $sales): bool
    {
        return $sales->buyers->includesBusinesses()
            && $sales->isAbroad()
            && array_filter($sales->kinds, static fn (SupplyKind $kind): bool => $kind->dependsOnVatNumber()) !== [];
    }

    private static function percentage(ScheduledTaxRate $rate): string
    {
        return TaxRatePercentage::fromPpm($rate->ratePpm);
    }
}
