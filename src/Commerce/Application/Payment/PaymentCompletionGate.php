<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Payment;

use Yiggle\Hive\Commerce\Domain\Model\PaymentMode;
use Yiggle\Hive\Commerce\Domain\Model\PaymentStatus;
use Yiggle\Hive\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Submission\Application\Completion\CompletionGateInterface;
use Yiggle\Hive\Submission\Application\Completion\CompletionStartFailed;
use Yiggle\Hive\Submission\Application\Completion\CompletionStatus;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Commerce gate: holds a submission with a positive total on a form that takes payments, then starts the payment.
 *
 * @internal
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
        return $this->paymentSettings->settingsFor($wizard)->getPaymentMode() === PaymentMode::Online
            && ($submission->getTotalAmountCents() ?? 0) > 0;
    }

    public function start(WizardFormInterface $wizard, WizardSubmissionInterface $submission): string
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
