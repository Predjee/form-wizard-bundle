<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Completion;

/**
 * State of a held submission as the visitor sees it, independent of what holds it (a payment, an approval).
 *
 * @api
 */
enum CompletionStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Failed = 'failed';
    case Expired = 'expired';
    case Refunded = 'refunded';

    /**
     * The visitor may start the held step again.
     */
    public function isRetryable(): bool
    {
        return match ($this) {
            self::Cancelled, self::Failed, self::Expired => true,
            self::Pending, self::Completed, self::Refunded => false,
        };
    }
}
