<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Validation;

use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Application\Validation\PriceValueProblems;
use Yiggle\FormWizardBundle\Form\Application\Validation\WizardDefinitionCheckInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * A form that collects payment needs an installed, enabled provider and something to charge.
 *
 * @internal
 */
final readonly class PaymentDefinitionCheck implements WizardDefinitionCheckInterface
{
    public function __construct(
        private PaymentProviderRegistryInterface $paymentProviders,
        private FormPaymentSettingsRepositoryInterface $paymentSettings,
    ) {
    }

    #[\Override]
    public function problems(WizardFormInterface $form, bool $hasPrices): array
    {
        $settings = $this->paymentSettings->settingsFor($form);
        if ($settings->getPaymentMode() === PaymentMode::None) {
            return [];
        }

        $problems = PriceValueProblems::of($settings->getFixedAmount(), 'the fixed amount');
        $provider = $settings->getPaymentProvider();
        if ($provider === null || $provider === '') {
            $problems[] = 'Payment is enabled, but no payment provider is chosen.';
        } elseif (! \array_key_exists($provider, $this->paymentProviders->all())) {
            $problems[] = \sprintf('The payment provider "%s" is not installed.', $provider);
        } elseif (! \array_key_exists($provider, $this->paymentProviders->enabled())) {
            $problems[] = \sprintf('The payment provider "%s" is not enabled.', $provider);
        }

        if (! $hasPrices && ($settings->getFixedAmount() ?? '') === '') {
            $problems[] = 'Payment is enabled, but the form has no prices or fixed amount.';
        }

        return $problems;
    }
}
