<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Domain\Model;

/**
 * Lifecycle of a submission, independent of any payment attempt (see ADR 009).
 *
 * @api
 */
enum SubmissionStatus: string
{
    case Submitted = 'submitted';
    case AwaitingPayment = 'awaiting_payment';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function canTransitionTo(self $status): bool
    {
        return ! $this->isFinal() || $status === $this;
    }

    public function isFinal(): bool
    {
        return match ($this) {
            self::Completed, self::Cancelled => true,
            self::Submitted, self::AwaitingPayment => false,
        };
    }
}
