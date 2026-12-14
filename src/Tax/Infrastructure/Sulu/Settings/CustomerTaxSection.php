<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Infrastructure\Sulu\Settings;

use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSummaryInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Form\Application\Admin\Settings\SecuredFormSettingsSectionInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\Hive\Form\Application\Validation\InvalidFormDefinition;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Ordering\Domain\Model\Buyers;
use Yiggle\Hive\Ordering\Domain\Model\ShopSettings;
use Yiggle\Hive\Ordering\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\Hive\Payment\Application\Admin\PaymentAdminKeys;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Payment\Infrastructure\Sulu\Settings\PaymentConditions;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Tax\Application\FormSales;
use Yiggle\Hive\Tax\Application\Regime\TaxQuoter;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;

/**
 * "Who buys?" and "Where are your customers?" for one form: the shop settings' answers, or the form's own. Only a
 * seller that charges tax sees it; the tax of a paying form follows the answers, read by the seller's regime.
 *
 * @internal
 */
final readonly class CustomerTaxSection implements SecuredFormSettingsSectionInterface, FormSettingsSummaryInterface
{
    private const string PREFIX = 'yiggle_hive.commerce.customers.';

    private const string CUSTOMERS = 'customers';

    private const string SHOP = 'shop';

    private const string OWN = 'own';

    /**
     * Read-only payload key: the seller charges tax, so who buys and where matter.
     */
    private const string CHARGES_TAX = 'sellerChargesTax';

    private const string SHOWN = PaymentConditions::COSTS_MONEY . ' && ' . self::CHARGES_TAX . ' == true';

    public function __construct(
        private FormPaymentSettingsRepositoryInterface $settings,
        private ShopSettingsRepositoryInterface $shopSettings,
        private FormSales $sales,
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
        return [self::CUSTOMERS, 'buyers', 'salesRegion'];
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
        $own = \sprintf('%s && %s == "%s"', self::SHOWN, self::CUSTOMERS, self::OWN);
        $section->title(self::PREFIX . 'title')
            ->help(self::PREFIX . 'info');
        $section->singleSelect(self::CUSTOMERS, self::PREFIX . 'customers')->required()
            ->visibleIf(self::SHOWN)
            ->defaultValue(self::SHOP)
            ->choices([
                self::SHOP => self::PREFIX . 'customers_shop',
                self::OWN => self::PREFIX . 'customers_own',
            ]);
        $section->singleSelect('buyers', self::PREFIX . 'buyers')->required()->colspan(6)
            ->visibleIf($own)
            ->choices([
                Buyers::Consumers->value => self::PREFIX . 'buyers_consumers',
                Buyers::ConsumersAndBusinesses->value => self::PREFIX . 'buyers_consumers_and_businesses',
                Buyers::Businesses->value => self::PREFIX . 'buyers_businesses',
            ]);
        $section->singleSelect('salesRegion', self::PREFIX . 'region')->required()->colspan(6)
            ->visibleIf($own)
            ->help(self::PREFIX . 'region_info')
            ->choices([
                SalesRegion::HomeCountry->value => self::PREFIX . 'region_home_country',
                SalesRegion::Abroad->value => self::PREFIX . 'region_abroad',
            ]);
    }

    /**
     * Who buys and where as they apply, so switching to the form's own answers starts from the shop's.
     */
    #[\Override]
    public function read(FormInterface $form): array
    {
        $sales = $this->sales->of($form);

        return [
            self::CUSTOMERS => $this->settings->settingsFor($form)->hasOwnCustomers() ? self::OWN : self::SHOP,
            'buyers' => $sales->buyers->value,
            'salesRegion' => $sales->region->value,
            self::CHARGES_TAX => $this->shop()->chargesTax(),
            // Read-only facts the notes beside these questions follow.
            'taxRegime' => $this->taxes->regimeAlias(),
            'taxIdChangesTax' => $this->taxes->taxIdChangesTax($sales->kinds),
            'supplyKinds' => array_map(static fn (SupplyKind $kind): string => $kind->value, $sales->kinds),
        ];
    }

    #[\Override]
    public function summary(FormInterface $form): ?SettingsSummary
    {
        if (! $this->shop()->chargesTax()) {
            return null;
        }
        $sales = $this->sales->of($form);

        return new SettingsSummary(self::PREFIX . 'summary', [
            'own' => $this->settings->settingsFor($form)->hasOwnCustomers() ? 'yes' : 'no',
            'buyers' => $sales->buyers->value,
            'region' => $sales->region->value,
        ]);
    }

    /**
     * A missing answer keeps what is stored; an unknown one is refused, as the tax follows it.
     */
    #[\Override]
    public function write(FormInterface $form, array $payload): void
    {
        $choice = $payload[self::CUSTOMERS] ?? null;
        if ($choice === null) {
            return;
        }

        $current = $this->settings->settingsFor($form);
        if ($choice === self::SHOP) {
            $this->settings->save($form, $current->withShopCustomers());

            return;
        }
        if ($choice !== self::OWN) {
            throw InvalidFormDefinition::forSetting(self::CUSTOMERS, self::PREFIX . 'customers_invalid');
        }

        $sales = $this->sales->of($form);
        $this->settings->save($form, $current->withOwnCustomers(
            self::answer($payload, 'buyers', Buyers::tryFrom(...)) ?? $sales->buyers,
            self::answer($payload, 'salesRegion', SalesRegion::tryFrom(...)) ?? $sales->region,
        ));
    }

    /**
     * @template T of \BackedEnum
     *
     * @param array<string, mixed> $payload
     * @param \Closure(string): ?T $from
     * @return T|null
     */
    private static function answer(array $payload, string $key, \Closure $from): ?\BackedEnum
    {
        $value = $payload[$key] ?? null;
        if ($value === null) {
            return null;
        }

        return (\is_string($value) ? $from($value) : null)
            ?? throw InvalidFormDefinition::forSetting($key, self::PREFIX . 'customers_invalid');
    }

    private function shop(): ShopSettings
    {
        return $this->shopSettings->find() ?? new ShopSettings();
    }
}
