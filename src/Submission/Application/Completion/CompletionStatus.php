<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Completion;

/**
 * Independent of what holds it (a payment, an approval).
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

    public function isRetryable(): bool
    {
        return match ($this) {
            self::Cancelled, self::Failed, self::Expired => true,
            self::Pending, self::Completed, self::Refunded => false,
        };
    }
}
