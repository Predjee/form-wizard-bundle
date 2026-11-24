<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Notification;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Domain\Submission\SubmissionStatus;

/**
 * Commerce lifecycle mails, sent for a payment status other than "paid"; the paid confirmation is the regular
 * customer mail.
 */
enum StatusMailType: string implements LifecycleMailTypeInterface
{
    case PaymentFailed = 'payment_failed';
    case PaymentReminder = 'payment_reminder';

    public function key(): string
    {
        return $this->value;
    }

    public function isDelayed(): bool
    {
        return $this === self::PaymentReminder;
    }

    public function appliesTo(PaymentStatus $status): bool
    {
        return match ($this) {
            self::PaymentFailed => \in_array($status, [PaymentStatus::Failed, PaymentStatus::Cancelled, PaymentStatus::Expired], true),
            self::PaymentReminder => \in_array($status, [PaymentStatus::Open, PaymentStatus::Pending], true),
        };
    }

    /**
     * Whether the mail fits the submission now: it still awaits payment and its latest attempt has a matching status.
     */
    public function appliesToSubmission(WizardSubmissionInterface $submission): bool
    {
        $payment = $submission->getLatestPayment();

        return $submission->getStatus() === SubmissionStatus::AwaitingPayment
            && $payment !== null
            && $this->appliesTo($payment->getStatus());
    }
}
