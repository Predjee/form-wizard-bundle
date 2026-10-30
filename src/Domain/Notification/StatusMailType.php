<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Notification;

use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;

/**
 * Customer mails sent for a payment status other than "paid"; the paid confirmation is the regular customer mail.
 */
enum StatusMailType: string
{
    case PaymentFailed = 'payment_failed';
    case PaymentReminder = 'payment_reminder';

    public function appliesTo(PaymentStatus $status): bool
    {
        return match ($this) {
            self::PaymentFailed => \in_array($status, [PaymentStatus::Failed, PaymentStatus::Cancelled, PaymentStatus::Expired], true),
            self::PaymentReminder => \in_array($status, [PaymentStatus::Open, PaymentStatus::Pending], true),
        };
    }
}
