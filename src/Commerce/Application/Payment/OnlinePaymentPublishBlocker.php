<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Payment;

use Yiggle\Hive\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Form\Application\Publishing\PublishBlockerInterface;
use Yiggle\Hive\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;

/**
 * An online form paid online needs a payment provider that is ready, or every visitor gets stuck at paying.
 *
 * @internal
 */
final readonly class OnlinePaymentPublishBlocker implements PublishBlockerInterface
{
    public function __construct(
        private FormCharges $charges,
        private FormPaymentSettingsRepositoryInterface $settings,
        private PaymentProviderRegistryInterface $providers,
    ) {
    }

    #[\Override]
    public function blocks(WizardFormInterface $form, bool $goingOnline): ?InvalidWizardDefinition
    {
        if (! $this->charges->collectsOnline($form)) {
            return null;
        }
        $provider = $this->settings->settingsFor($form)->getPaymentProvider();
        if ($provider !== null && \array_key_exists($provider, $this->providers->enabled())) {
            return null;
        }

        return $goingOnline
            ? InvalidWizardDefinition::forSetting('status', 'yiggle_hive.form.status_needs_payment')
            : InvalidWizardDefinition::forSetting('paymentProvider', 'yiggle_hive.commerce.payment.online_needs_provider');
    }
}
