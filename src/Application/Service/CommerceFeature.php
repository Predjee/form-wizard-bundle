<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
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
        return $this->enabled && $form->getPaymentSettings()->getPaymentMode() !== PaymentMode::None;
    }
}
