<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\Shop;

use Psr\Clock\ClockInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Tax\ScheduledTaxRate;
use Yiggle\FormWizardBundle\Commerce\Application\Tax\TaxRates;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Buyers;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SalesRegion;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\ShopSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Shop\TaxRatePercentage;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;

/**
 * What the shop settings still need or an administrator should know (ADR 021): business details an invoice lacks, a
 * bundled rate the administrator overrides, a bundled rate change within {@see self::NOTICE_DAYS} days, and for a form
 * that sells to businesses in other EU countries, VAT numbers that are not checked in the EU VAT register.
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
    ) {
    }

    /**
     * @param PaymentSettings|null $form the Payment tab answers of the form the issues are shown for
     * @return list<ShopSetupIssue>
     */
    public function issues(?PaymentSettings $form = null): array
    {
        $settings = $this->settings->find() ?? new ShopSettings();
        $issues = [];
        $missing = ShopSettingsSummaries::missingDetails($settings);
        if ($missing !== []) {
            $issues[] = ShopSetupIssue::missingDetails($missing);
        }
        if (! $settings->chargesVat()) {
            return $issues;
        }
        if ($form !== null && self::sellsToEuBusinesses($form) && ! $settings->checksVatNumbers()) {
            $issues[] = ShopSetupIssue::vatNumbersUnchecked();
        }

        $this->rates->reset();
        $today = $this->clock->now()->setTime(0, 0);
        foreach (SellerTaxRateSchedule::CATEGORIES as $category) {
            array_push($issues, ...$this->rateIssues($settings->getCountry(), $category, $today));
        }

        return $issues;
    }

    /**
     * @return list<ShopSetupIssue>
     */
    private function rateIssues(string $country, TaxCategory $category, \DateTimeImmutable $today): array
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

        $issues = [];
        $current = $rateOn($today);
        $bundledToday = null;
        foreach ($schedule as $rate) {
            if (! $rate->setByAdministrator && $rate->since <= $today) {
                $bundledToday = $rate;
            }
        }
        if ($current?->setByAdministrator === true && $bundledToday !== null && $bundledToday->rateBasisPoints !== $current->rateBasisPoints) {
            $issues[] = ShopSetupIssue::rateOverridden($category, self::percentage($current), self::percentage($bundledToday));
        }

        $noticeUntil = $today->modify(\sprintf('+%d days', self::NOTICE_DAYS));
        foreach ($schedule as $bundled) {
            if ($bundled->setByAdministrator || $bundled->since <= $today) {
                continue;
            }
            $then = $rateOn($bundled->since);
            if ($then !== null && $then->setByAdministrator && $then->rateBasisPoints !== $bundled->rateBasisPoints) {
                $issues[] = ShopSetupIssue::rateChangeOverridden($category, self::percentage($then), self::percentage($bundled), $bundled->since);
            } elseif ($bundled->since <= $noticeUntil && $current !== null && $current->rateBasisPoints !== $bundled->rateBasisPoints) {
                $issues[] = ShopSetupIssue::rateChangeComing($category, self::percentage($current), self::percentage($bundled), $bundled->since);
            }
        }

        return $issues;
    }

    private static function sellsToEuBusinesses(PaymentSettings $form): bool
    {
        return $form->getBuyers() !== Buyers::Consumers && $form->getSalesRegion() === SalesRegion::EuropeanUnion;
    }

    private static function percentage(ScheduledTaxRate $rate): string
    {
        return TaxRatePercentage::fromBasisPoints($rate->rateBasisPoints);
    }
}
