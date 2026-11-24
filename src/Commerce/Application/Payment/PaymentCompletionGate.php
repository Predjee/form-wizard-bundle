<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Payment;

use Yiggle\FormWizardBundle\Application\Contract\CompletionGateInterface;
use Yiggle\FormWizardBundle\Application\Data\CompletionStatus;
use Yiggle\FormWizardBundle\Application\Exception\CompletionStartFailed;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;

/**
 * Commerce gate: holds a submission with a positive total on a form that takes payments, then starts the payment.
 */
final readonly class PaymentCompletionGate implements CompletionGateInterface
{
    public function __construct(
        private WizardPaymentInitiatorInterface $paymentInitiator,
        private FormPaymentSettingsRepositoryInterface $paymentSettings,
        private PaymentStatusProcessor $statusProcessor,
    ) {
    }

    public function holds(WizardFormInterface $wizard, WizardSubmissionInterface $submission): bool
    {
        return $this->paymentSettings->settingsFor($wizard)->getPaymentMode() !== PaymentMode::None
            && ($submission->getTotalAmountCents() ?? 0) > 0;
    }

    public function start(WizardFormInterface $wizard, WizardSubmissionInterface $submission): ?string
    {
        try {
            return $this->paymentInitiator->startPayment($wizard, $submission);
        } catch (\Throwable $e) {
            // The initiator has marked the attempt failed and dispatched WizardPaymentFailedEvent.
            throw new CompletionStartFailed($submission->getUuid(), $e);
        }
    }

    public function status(WizardSubmissionInterface $submission): CompletionStatus
    {
        return match ($this->statusProcessor->processBySubmissionUuid($submission->getUuid()) ?? PaymentStatus::Pending) {
            PaymentStatus::Open, PaymentStatus::Pending => CompletionStatus::Pending,
            PaymentStatus::Completed => CompletionStatus::Completed,
            PaymentStatus::Cancelled => CompletionStatus::Cancelled,
            PaymentStatus::Failed => CompletionStatus::Failed,
            PaymentStatus::Expired => CompletionStatus::Expired,
            PaymentStatus::Refunded => CompletionStatus::Refunded,
        };
    }
}
