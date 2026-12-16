<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Infrastructure\Sulu\Overview;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Yiggle\Hive\Form\Application\Admin\Overview\FormOverview;
use Yiggle\Hive\Form\Application\Admin\Overview\FormOverviewWarningsInterface;
use Yiggle\Hive\Form\Application\Admin\Overview\OverviewWarning;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Ordering\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\Hive\Payment\Application\Admin\PaymentAdminKeys;
use Yiggle\Hive\Payment\Application\FormCharges;
use Yiggle\Hive\Payment\Application\PaymentProviderRegistryInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Tax\Application\FormSales;
use Yiggle\Hive\Tax\Application\Regime\TaxQuoter;
use Yiggle\Hive\Tax\Application\Sales;

/**
 * Warns, for who may see the payment settings, when payment is on without a provider that can take it, and when the
 * customers the form sells to, from its own answers or the shop settings, need a field it does not have.
 *
 * @internal
 */
final readonly class PaymentWarnings implements FormOverviewWarningsInterface
{
    private const string PREFIX = 'yiggle_hive.form.overview.warnings.';

    public function __construct(
        private FormPaymentSettingsRepositoryInterface $paymentSettings,
        private PaymentProviderRegistryInterface $paymentProviders,
        private SecurityCheckerInterface $securityChecker,
        private FormCharges $charges,
        private TaxQuoter $taxes,
        private FormSales $sales,
        private ShopSettingsRepositoryInterface $shopSettings,
    ) {
    }

    #[\Override]
    public function warnings(FormInterface $form): array
    {
        if (! $this->securityChecker->hasPermission(PaymentAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            return [];
        }

        if (! $this->charges->costsMoney($form)) {
            return [];
        }

        $settings = $this->paymentSettings->settingsFor($form);
        $warnings = [];
        $provider = $settings->getPaymentProvider();
        if ($settings->getPaymentMode() === PaymentMode::Online && ($provider === null || ! \array_key_exists($provider, $this->paymentProviders->enabled()))) {
            $warnings[] = new OverviewWarning(self::PREFIX . 'no_provider', FormSettingsTab::PAYMENT, 'commerce.payment');
        }

        foreach ($this->missingRoles($form, $this->sales->of($form)) as $role) {
            $warnings[] = new OverviewWarning(self::PREFIX . 'missing_role.' . $role->value, FormOverview::STEPS_TAB);
        }

        return $warnings;
    }

    /**
     * @return list<FieldRole>
     */
    private function missingRoles(FormInterface $form, Sales $sales): array
    {
        if (! ($this->shopSettings->find()?->chargesTax() ?? true)) {
            return [];
        }
        $needed = [];
        if ($sales->buyers->includesBusinesses() && $this->taxes->taxIdChangesTax($sales->kinds)) {
            $needed[] = FieldRole::TaxId;
        }
        if ($sales->isAbroad()) {
            $needed[] = FieldRole::BillingCountry;
        }

        foreach ($form->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $role = FieldRole::fromConfig($stepField->getField()->getConfig()['role'] ?? null);
                $needed = array_values(array_filter($needed, static fn (FieldRole $missing): bool => $missing !== $role));
            }
        }

        return $needed;
    }
}
