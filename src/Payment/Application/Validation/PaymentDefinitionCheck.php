<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application\Validation;

use Yiggle\Hive\Form\Application\Validation\PriceValueProblems;
use Yiggle\Hive\Form\Application\Validation\WizardDefinitionCheckInterface;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Payment\Application\FormCharges;
use Yiggle\Hive\Payment\Application\PaymentProviderRegistryInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;

/**
 * A fixed amount is a valid price, and a form paid online needs an installed, enabled provider.
 *
 * @internal
 */
final readonly class PaymentDefinitionCheck implements WizardDefinitionCheckInterface
{
    public function __construct(
        private PaymentProviderRegistryInterface $paymentProviders,
        private FormPaymentSettingsRepositoryInterface $paymentSettings,
        private FormCharges $charges,
    ) {
    }

    #[\Override]
    public function problems(WizardFormInterface $form, bool $hasPrices): array
    {
        $settings = $this->paymentSettings->settingsFor($form);
        $problems = PriceValueProblems::of($settings->getFixedAmount(), 'the fixed amount');
        if ($settings->getPaymentMode() !== PaymentMode::Online || ! $this->charges->costsMoney($form)) {
            return $problems;
        }

        $provider = $settings->getPaymentProvider();
        if ($provider === null || $provider === '') {
            $problems[] = 'Payment is enabled, but no payment provider is chosen.';
        } elseif (! \array_key_exists($provider, $this->paymentProviders->all())) {
            $problems[] = \sprintf('The payment provider "%s" is not installed.', $provider);
        } elseif (! \array_key_exists($provider, $this->paymentProviders->enabled())) {
            $problems[] = \sprintf('The payment provider "%s" is not enabled.', $provider);
        }

        return $problems;
    }
}
