<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Infrastructure\Sulu\Settings;

use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSummaryInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Form\Application\Admin\Settings\SecuredFormSettingsSectionInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsChoiceCard;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\Hive\Form\Application\Validation\InvalidFormDefinition;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Ordering\Domain\Model\Buyers;
use Yiggle\Hive\Payment\Application\Admin\PaymentAdminKeys;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Payment\Infrastructure\Sulu\Settings\PaymentConditions;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Tax\Application\Regime\TaxQuoter;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;

/**
 * "What do visitors pay for?", "Who buys?" and "Where are your customers?": the questions the tax of a paying form
 * follows, read by the regime of the seller's country.
 *
 * @internal
 */
final readonly class CustomerTaxSection implements SecuredFormSettingsSectionInterface, FormSettingsSummaryInterface
{
    private const string PREFIX = 'yiggle_hive.commerce.customers.';

    /**
     * Read-only payload key: the form sells beyond a ticket to consumers at home, so the questions show.
     */
    private const string OWN_CUSTOMERS = 'ownCustomers';

    /**
     * A simple registration keeps the defaults and never sees these tax questions; a form that already sells to
     * businesses, abroad or something else keeps them.
     */
    private const string SHOWN = PaymentConditions::COSTS_MONEY . ' && ' . self::OWN_CUSTOMERS . ' == true';

    public function __construct(
        private FormPaymentSettingsRepositoryInterface $settings,
        private TaxQuoter $taxes,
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
            ->visibleIf(self::SHOWN)
            ->defaultValue(SupplyKind::Admission->value)
            ->cards(array_combine(
                array_map(static fn (SupplyKind $kind): string => $kind->value, SupplyKind::cases()),
                array_map(self::supplyKindCard(...), SupplyKind::cases()),
            ));
        $section->singleSelect('buyers', self::PREFIX . 'buyers')->required()->colspan(6)
            ->visibleIf(self::SHOWN)
            ->defaultValue(Buyers::Consumers->value)
            ->choices([
                Buyers::Consumers->value => self::PREFIX . 'buyers_consumers',
                Buyers::ConsumersAndBusinesses->value => self::PREFIX . 'buyers_consumers_and_businesses',
                Buyers::Businesses->value => self::PREFIX . 'buyers_businesses',
            ]);
        $section->singleSelect('salesRegion', self::PREFIX . 'region')->required()->colspan(6)
            ->visibleIf(self::SHOWN)
            ->defaultValue(SalesRegion::HomeCountry->value)
            ->help(self::PREFIX . 'region_info')
            ->choices([
                SalesRegion::HomeCountry->value => self::PREFIX . 'region_home_country',
                SalesRegion::Abroad->value => self::PREFIX . 'region_abroad',
            ]);
    }

    #[\Override]
    public function read(FormInterface $form): array
    {
        $settings = $this->settings->settingsFor($form);

        return [
            'supplyKind' => $settings->getSupplyKind()->value,
            'buyers' => $settings->getBuyers()->value,
            'salesRegion' => $settings->getSalesRegion()->value,
            self::OWN_CUSTOMERS => $settings->hasOwnCustomers(),
            // Read-only facts of the seller's tax regime the notes beside these questions follow.
            'taxRegime' => $this->taxes->regimeAlias(),
            'taxIdChangesTax' => array_values(array_map(
                static fn (SupplyKind $kind): string => $kind->value,
                array_filter(SupplyKind::cases(), $this->taxes->taxIdChangesTax(...)),
            )),
        ];
    }

    #[\Override]
    public function summary(FormInterface $form): ?SettingsSummary
    {
        $settings = $this->settings->settingsFor($form);
        if (! $settings->hasOwnCustomers()) {
            return null;
        }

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
    public function write(FormInterface $form, array $payload): void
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
            ?? throw InvalidFormDefinition::forSetting('supplyKind', self::PREFIX . 'supply_kind_invalid');
    }

    private static function supplyKindCard(SupplyKind $kind): SettingsChoiceCard
    {
        $key = self::PREFIX . 'supply_kind_' . $kind->value;

        return new SettingsChoiceCard($key, $key . '_info', match ($kind) {
            SupplyKind::Admission => 'ticket',
            SupplyKind::Service => 'users',
            SupplyKind::GoodsSent => 'truck',
            SupplyKind::GoodsCollected => 'bag',
            SupplyKind::Digital => 'download',
            SupplyKind::VirtualEvent => 'video',
        });
    }
}
