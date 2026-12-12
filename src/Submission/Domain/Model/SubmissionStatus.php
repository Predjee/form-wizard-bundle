<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Domain\Model;

/**
 * Lifecycle of a submission, independent of any payment attempt.
 *
 * @api
 */
enum SubmissionStatus: string
{
    case Submitted = 'submitted';
    case AwaitingPayment = 'awaiting_payment';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /**
     * A completed registration can still be withdrawn; nothing else leaves a final status.
     */
    public function canTransitionTo(self $status): bool
    {
        return ! $this->isFinal() || $status === $this || ($this === self::Completed && $status === self::Cancelled);
    }

    public function canBeCancelled(): bool
    {
        return $this !== self::Cancelled;
    }

    public function isFinal(): bool
    {
        return match ($this) {
            self::Completed, self::Cancelled => true,
            self::Submitted, self::AwaitingPayment => false,
        };
    }
}
