<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application;

use Yiggle\Hive\Form\Application\Publishing\PublishBlockerInterface;
use Yiggle\Hive\Form\Application\Validation\InvalidFormDefinition;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;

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
    public function blocks(FormInterface $form, bool $goingOnline): ?InvalidFormDefinition
    {
        if (! $this->charges->collectsOnline($form)) {
            return null;
        }
        $provider = $this->settings->settingsFor($form)->getPaymentProvider();
        if ($provider !== null && \array_key_exists($provider, $this->providers->enabled())) {
            return null;
        }

        return $goingOnline
            ? InvalidFormDefinition::forSetting('status', 'yiggle_hive.form.status_needs_payment')
            : InvalidFormDefinition::forSetting('paymentProvider', 'yiggle_hive.commerce.payment.online_needs_provider');
    }
}
