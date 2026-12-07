<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Payment;

use Yiggle\Hive\Commerce\Domain\Model\PaymentMode;
use Yiggle\Hive\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Form\Application\Commerce\FormPaymentProfileInterface;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;

/**
 * @internal
 */
final readonly class FormPaymentProfile implements FormPaymentProfileInterface
{
    public function __construct(
        private FormPaymentSettingsRepositoryInterface $settings,
    ) {
    }

    #[\Override]
    public function collectsPayment(WizardFormInterface $form): bool
    {
        return $this->settings->settingsFor($form)->getPaymentMode() !== PaymentMode::None;
    }

    #[\Override]
    public function currency(WizardFormInterface $form): string
    {
        return $this->settings->settingsFor($form)->getCurrency();
    }

    #[\Override]
    public function showsReceipt(WizardFormInterface $form): bool
    {
        return $this->settings->settingsFor($form)->getShowReceipt();
    }
}
