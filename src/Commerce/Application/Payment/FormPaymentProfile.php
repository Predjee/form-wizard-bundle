<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Payment;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Application\Commerce\FormPaymentProfileInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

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
