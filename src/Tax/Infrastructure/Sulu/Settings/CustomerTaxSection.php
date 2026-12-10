<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Infrastructure\Sulu\Settings;

use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSummaryInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Form\Application\Admin\Settings\SecuredFormSettingsSectionInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\Hive\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Ordering\Domain\Model\Buyers;
use Yiggle\Hive\Payment\Application\Admin\PaymentAdminKeys;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Payment\Infrastructure\Sulu\Settings\PaymentConditions;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;

/**
 * "What do visitors pay for?", "Who buys?" and "Where are your customers?": the questions the VAT of a paying form
 * follows. What is sold decides whose VAT applies to a customer abroad.
 *
 * @internal
 */
final readonly class CustomerTaxSection implements SecuredFormSettingsSectionInterface, FormSettingsSummaryInterface
{
    private const string PREFIX = 'yiggle_hive.commerce.customers.';

    public function __construct(
        private FormPaymentSettingsRepositoryInterface $settings,
    ) {
    }

    #[\Override]
    public function securityContext(): string
    {
        return PaymentAdminKeys::SECURITY_CONTEXT;
    }

    #[\Override]
    public static function key(): string
    {
        return 'commerce.customers';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return ['supplyKind', 'buyers', 'salesRegion'];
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
        $section->title(self::PREFIX . 'title')
            ->help(self::PREFIX . 'info');
        $section->singleSelect('supplyKind', self::PREFIX . 'supply_kind')->required()
            ->visibleIf(PaymentConditions::COSTS_MONEY)
            ->param('display', 'cards')
            ->defaultValue(SupplyKind::Admission->value)
            ->choices(array_combine(
                array_map(static fn (SupplyKind $kind): string => $kind->value, SupplyKind::cases()),
                array_map(static fn (SupplyKind $kind): string => self::PREFIX . 'supply_kind_' . $kind->value, SupplyKind::cases()),
            ));
        $section->singleSelect('buyers', self::PREFIX . 'buyers')->required()->colspan(6)
            ->visibleIf(PaymentConditions::COSTS_MONEY)
            ->defaultValue(Buyers::Consumers->value)
            ->choices([
                Buyers::Consumers->value => self::PREFIX . 'buyers_consumers',
                Buyers::ConsumersAndBusinesses->value => self::PREFIX . 'buyers_consumers_and_businesses',
                Buyers::Businesses->value => self::PREFIX . 'buyers_businesses',
            ]);
        $section->singleSelect('salesRegion', self::PREFIX . 'region')->required()->colspan(6)
            ->visibleIf(PaymentConditions::COSTS_MONEY)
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
            'supplyKind' => $settings->getSupplyKind()->value,
            'buyers' => $settings->getBuyers()->value,
            'salesRegion' => $settings->getSalesRegion()->value,
        ];
    }

    #[\Override]
    public function summary(WizardFormInterface $form): SettingsSummary
    {
        $settings = $this->settings->settingsFor($form);

        return new SettingsSummary(self::PREFIX . 'summary', [
            'kind' => $settings->getSupplyKind()->value,
            'buyers' => $settings->getBuyers()->value,
            'region' => $settings->getSalesRegion()->value,
        ]);
    }

    /**
     * A missing answer keeps what is stored; what is sold decides the VAT, so an unknown kind is refused.
     */
    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        $current = $this->settings->settingsFor($form);
        $kind = self::supplyKind($payload['supplyKind'] ?? null);
        $buyers = \is_string($payload['buyers'] ?? null) ? Buyers::tryFrom($payload['buyers']) : null;
        $region = \is_string($payload['salesRegion'] ?? null) ? SalesRegion::tryFrom($payload['salesRegion']) : null;
        if ($kind === null && $buyers === null && $region === null) {
            return;
        }

        $this->settings->save($form, $current
            ->withSupplyKind($kind ?? $current->getSupplyKind())
            ->withBuyers($buyers ?? $current->getBuyers())
            ->withSalesRegion($region ?? $current->getSalesRegion()));
    }

    private static function supplyKind(mixed $value): ?SupplyKind
    {
        if ($value === null) {
            return null;
        }

        return (\is_string($value) ? SupplyKind::tryFrom($value) : null)
            ?? throw InvalidWizardDefinition::forSetting('supplyKind', self::PREFIX . 'supply_kind_invalid');
    }
}
