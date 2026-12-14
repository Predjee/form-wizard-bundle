<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Submission\Application\Completion\CompletionGateInterface;
use Yiggle\Hive\Submission\Application\Completion\CompletionStartFailed;
use Yiggle\Hive\Submission\Application\Completion\CompletionStatus;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Commerce gate: holds a submission with a positive total on a form that takes payments, then starts the payment.
 *
 * @internal
 */
final readonly class PaymentCompletionGate implements CompletionGateInterface
{
    public function __construct(
        private PaymentInitiatorInterface $paymentInitiator,
        private FormPaymentSettingsRepositoryInterface $paymentSettings,
        private PaymentStatusProcessor $statusProcessor,
    ) {
    }

    public function holds(FormInterface $form, SubmissionInterface $submission): bool
    {
        return $this->paymentSettings->settingsFor($form)->getPaymentMode() === PaymentMode::Online
            && ($submission->getTotalAmountMinor() ?? 0) > 0;
    }

    public function start(FormInterface $form, SubmissionInterface $submission): string
    {
        try {
            return $this->paymentInitiator->startPayment($form, $submission);
        } catch (\Throwable $e) {
            // The initiator has marked the attempt failed and dispatched PaymentFailedEvent.
            throw new CompletionStartFailed($submission->getUuid(), $e);
        }
    }

    public function status(SubmissionInterface $submission): CompletionStatus
    {
        return match ($this->statusProcessor->processBySubmissionUuid($submission->getUuid()) ?? PaymentStatus::Pending) {
            PaymentStatus::Open, PaymentStatus::Pending => CompletionStatus::Pending,
            PaymentStatus::Completed, PaymentStatus::ChargedBack => CompletionStatus::Completed,
            PaymentStatus::Cancelled => CompletionStatus::Cancelled,
            PaymentStatus::Failed => CompletionStatus::Failed,
            PaymentStatus::Expired => CompletionStatus::Expired,
            PaymentStatus::Refunded => CompletionStatus::Refunded,
        };
    }
}
