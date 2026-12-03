<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Overview;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Overview\FormOverviewWarningsInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Overview\OverviewWarning;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * Warns, for who may see the payment settings, when payment is on without a provider that can take it.
 *
 * @internal
 */
final readonly class PaymentWarnings implements FormOverviewWarningsInterface
{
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
        $provider = $settings->getPaymentProvider();
        if ($settings->getPaymentMode() === PaymentMode::None
            || ($provider !== null && \array_key_exists($provider, $this->paymentProviders->enabled()))) {
            return [];
        }

        return [new OverviewWarning('yiggle_form_wizard.form.overview.warnings.no_provider', FormSettingsTab::PAYMENT, 'commerce.payment')];
    }
}
