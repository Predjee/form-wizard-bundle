<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Commerce;

use Yiggle\FormWizardBundle\Application\Commerce\Contract\WizardPaymentInitiatorInterface;
use Yiggle\FormWizardBundle\Application\Commerce\Payment\PaymentInitiationFailed;
use Yiggle\FormWizardBundle\Application\Contract\CompletionGateInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentMode;

/**
 * Commerce gate: holds a submission with a positive total on a form that takes payments, then starts the payment.
 */
final readonly class PaymentCompletionGate implements CompletionGateInterface
{
    public function __construct(
        private WizardPaymentInitiatorInterface $paymentInitiator,
    ) {
    }

    public function holds(WizardFormInterface $wizard, WizardSubmissionInterface $submission): bool
    {
        return $wizard->getPaymentSettings()->getPaymentMode() !== PaymentMode::None
            && ($submission->getTotalAmountCents() ?? 0) > 0;
    }

    public function start(WizardFormInterface $wizard, WizardSubmissionInterface $submission): ?string
    {
        try {
            return $this->paymentInitiator->startPayment($wizard, $submission);
        } catch (\Throwable $e) {
            // The initiator has marked the attempt failed and dispatched WizardPaymentFailedEvent.
            throw new PaymentInitiationFailed($submission->getUuid(), $e);
        }
    }
}
