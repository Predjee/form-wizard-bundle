<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Mail;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Form\Domain\Mail\LifecycleMailTypeInterface;

/**
 * Commerce lifecycle mails, sent for a payment status other than "paid"; the paid confirmation is the regular
 * customer mail.
 *
 * @internal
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
}
