<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Infrastructure\Sulu\Overview;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Yiggle\Hive\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\Hive\Commerce\Application\Admin\Shop\ShopSettingsSummaries;
use Yiggle\Hive\Commerce\Application\Admin\Shop\ShopSetupCheck;
use Yiggle\Hive\Commerce\Application\Admin\Shop\ShopSetupIssue;
use Yiggle\Hive\Commerce\Application\Payment\FormCharges;
use Yiggle\Hive\Commerce\Application\Tax\FormTaxCategories;
use Yiggle\Hive\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Form\Application\Admin\Overview\FormOverviewWarningsInterface;
use Yiggle\Hive\Form\Application\Admin\Overview\OverviewWarning;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;

/**
 * The shop setup check on the overview of a form that takes payment, for who may see the shop settings:
 * one sentence per issue, linking to the section of the shop settings where it is fixed.
 *
 * @internal
 */
final readonly class ShopSetupWarnings implements FormOverviewWarningsInterface
{
    private const string PREFIX = 'yiggle_hive.form.overview.warnings.shop.';

    public function __construct(
        private ShopSetupCheck $check,
        private FormTaxCategories $taxCategories,
        private FormCharges $charges,
        private FormPaymentSettingsRepositoryInterface $paymentSettings,
        private SecurityCheckerInterface $securityChecker,
        private RequestStack $requestStack,
    ) {
    }

    #[\Override]
    public function warnings(WizardFormInterface $form): array
    {
        if (! $this->securityChecker->hasPermission(CommerceAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            return [];
        }
        if (! $this->charges->costsMoney($form)) {
            return [];
        }
        $settings = $this->paymentSettings->settingsFor($form);

        return array_map($this->warning(...), $this->check->issues($settings, $this->taxCategories->of($form)));
    }

    private function warning(ShopSetupIssue $issue): OverviewWarning
    {
        $section = $issue->type === ShopSetupIssue::MISSING_DETAILS ? ShopSettingsSummaries::BUSINESS : ShopSettingsSummaries::VAT;
        $parameters = match ($issue->type) {
            ShopSetupIssue::MISSING_DETAILS => [
                'count' => \count($issue->settings),
            ],
            ShopSetupIssue::OFFICIAL_RATES_DIFFER => [
                'count' => $issue->count ?? 0,
            ],
            default => array_filter([
                'category' => $issue->category?->value,
                'rate' => $issue->rate,
                'other' => $issue->otherRate,
                'date' => $issue->date === null ? null : $this->date($issue->date),
            ], static fn (?string $value): bool => $value !== null),
        };

        return new OverviewWarning(self::PREFIX . $issue->type, CommerceAdminKeys::OVERVIEW_TAB_SHOP_SETTINGS, $section, $parameters);
    }

    private function date(\DateTimeImmutable $date): string
    {
        $locale = $this->requestStack->getCurrentRequest()?->getLocale() ?? \Locale::getDefault();
        $formatted = new \IntlDateFormatter($locale, \IntlDateFormatter::LONG, \IntlDateFormatter::NONE, $date->getTimezone())->format($date);

        return \is_string($formatted) ? $formatted : $date->format('Y-m-d');
    }
}
