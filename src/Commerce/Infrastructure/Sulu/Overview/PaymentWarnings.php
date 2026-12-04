<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Overview;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SalesRegion;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Overview\FormOverview;
use Yiggle\FormWizardBundle\Form\Application\Admin\Overview\FormOverviewWarningsInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Overview\OverviewWarning;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FieldRole;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * Warns, for who may see the payment settings, when payment is on without a provider that can take it, and when the
 * answers to "Who buys?" and "Where are your customers?" need a field the form does not have.
 *
 * @internal
 */
final readonly class PaymentWarnings implements FormOverviewWarningsInterface
{
    private const string PREFIX = 'yiggle_form_wizard.form.overview.warnings.';

    public function __construct(
        private FormPaymentSettingsRepositoryInterface $paymentSettings,
        private PaymentProviderRegistryInterface $paymentProviders,
        private SecurityCheckerInterface $securityChecker,
    ) {
    }

    #[\Override]
    public function warnings(WizardFormInterface $form): array
    {
        if (! $this->securityChecker->hasPermission(CommerceAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            return [];
        }

        $settings = $this->paymentSettings->settingsFor($form);
        if ($settings->getPaymentMode() === PaymentMode::None) {
            return [];
        }

        $warnings = [];
        $provider = $settings->getPaymentProvider();
        if ($provider === null || ! \array_key_exists($provider, $this->paymentProviders->enabled())) {
            $warnings[] = new OverviewWarning(self::PREFIX . 'no_provider', FormSettingsTab::PAYMENT, 'commerce.payment');
        }

        foreach ($this->missingRoles($form, $settings) as $role) {
            $warnings[] = new OverviewWarning(self::PREFIX . 'missing_role.' . $role->value, FormOverview::STEPS_TAB);
        }

        return $warnings;
    }

    /**
     * @return list<FieldRole>
     */
    private function missingRoles(WizardFormInterface $form, PaymentSettings $settings): array
    {
        $needed = [];
        if ($settings->getBuyers()->includesBusinesses()) {
            $needed[] = FieldRole::VatNumber;
        }
        if ($settings->getSalesRegion() === SalesRegion::EuropeanUnion) {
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
