<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Buyers;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SalesRegion;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSummaryInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SecuredFormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * "Who buys?" and "Where are your customers?": the questions the VAT of a paying form follows (ADR 019).
 *
 * @internal
 */
final readonly class CustomerTaxSection implements SecuredFormSettingsSectionInterface, FormSettingsSummaryInterface
{
    private const string PREFIX = 'yiggle_form_wizard.commerce.customers.';

    public function __construct(
        private FormPaymentSettingsRepositoryInterface $settings,
    ) {
    }

    #[\Override]
    public function securityContext(): string
    {
        return CommerceAdminKeys::SECURITY_CONTEXT;
    }

    #[\Override]
    public static function key(): string
    {
        return 'commerce.customers';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return ['buyers', 'salesRegion'];
    }

    #[\Override]
    public function tab(): string
    {
        return FormSettingsTab::PAYMENT;
    }

    #[\Override]
    public function position(): int
    {
        return 150;
    }

    #[\Override]
    public function isAvailable(): bool
    {
        return true;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $paying = 'paymentMode != "' . PaymentMode::None->value . '"';
        $section->title(self::PREFIX . 'title')
            ->help(self::PREFIX . 'info');
        $section->singleSelect('buyers', self::PREFIX . 'buyers')->required()->colspan(6)
            ->visibleIf($paying)
            ->defaultValue(Buyers::Consumers->value)
            ->choices([
                Buyers::Consumers->value => self::PREFIX . 'buyers_consumers',
                Buyers::ConsumersAndBusinesses->value => self::PREFIX . 'buyers_consumers_and_businesses',
                Buyers::Businesses->value => self::PREFIX . 'buyers_businesses',
            ]);
        $section->singleSelect('salesRegion', self::PREFIX . 'region')->required()->colspan(6)
            ->visibleIf($paying)
            ->defaultValue(SalesRegion::HomeCountry->value)
            ->help(self::PREFIX . 'region_info')
            ->choices([
                SalesRegion::HomeCountry->value => self::PREFIX . 'region_home_country',
                SalesRegion::EuropeanUnion->value => self::PREFIX . 'region_eu',
            ]);
    }

    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        $settings = $this->settings->settingsFor($form);

        return [
            'buyers' => $settings->getBuyers()->value,
            'salesRegion' => $settings->getSalesRegion()->value,
        ];
    }

    #[\Override]
    public function summary(WizardFormInterface $form): SettingsSummary
    {
        $settings = $this->settings->settingsFor($form);

        return new SettingsSummary(self::PREFIX . 'summary', [
            'buyers' => $settings->getBuyers()->value,
            'region' => $settings->getSalesRegion()->value,
        ]);
    }

    /**
     * A missing or unknown answer keeps what is stored.
     */
    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        $current = $this->settings->settingsFor($form);
        $buyers = \is_string($payload['buyers'] ?? null) ? Buyers::tryFrom($payload['buyers']) : null;
        $region = \is_string($payload['salesRegion'] ?? null) ? SalesRegion::tryFrom($payload['salesRegion']) : null;
        if ($buyers === null && $region === null) {
            return;
        }

        $this->settings->save($form, $current
            ->withBuyers($buyers ?? $current->getBuyers())
            ->withSalesRegion($region ?? $current->getSalesRegion()));
    }
}
