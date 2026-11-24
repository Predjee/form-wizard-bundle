<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;

/**
 * Single answer to "does commerce play a part here", so admin, export, mails, webhooks and the
 * frontend hide payment data the same way when `yiggle_form_wizard.commerce.enabled` is false.
 */
final readonly class CommerceFeature
{
    public function __construct(
        #[Autowire(param: 'yiggle_form_wizard.commerce.enabled')]
        private bool $enabled,
        private ?FormPaymentSettingsRepositoryInterface $paymentSettings = null,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * True when the form collects a payment. A payment mode stored while commerce was enabled is ignored
     * once it is disabled.
     */
    public function collectsPayment(WizardFormInterface $form): bool
    {
        return ($this->settings($form)?->getPaymentMode() ?? PaymentMode::None) !== PaymentMode::None;
    }

    /**
     * ISO 4217 code that prices of the form are shown in.
     */
    public function currency(WizardFormInterface $form): string
    {
        return ($this->settings($form) ?? new PaymentSettings())->getCurrency();
    }

    /**
     * True when the form shows a live receipt next to its steps.
     */
    public function showsReceipt(WizardFormInterface $form): bool
    {
        return $this->settings($form)?->getShowReceipt() ?? false;
    }

    private function settings(WizardFormInterface $form): ?PaymentSettings
    {
        return $this->enabled ? $this->paymentSettings?->settingsFor($form) : null;
    }
}
