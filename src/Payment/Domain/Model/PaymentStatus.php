<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Domain\Model;

/**
 * @api
 * @experimental
 */
enum PaymentStatus: string
{
    case Open = 'open';
    case Pending = 'pending';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Failed = 'failed';

    case Expired = 'expired';
    case Refunded = 'refunded';

    public function canTransitionTo(self $status): bool
    {
        return match ($this) {
            self::Completed => \in_array($status, [self::Completed, self::Refunded], true),
            self::Refunded => $status === self::Refunded,
            self::Open, self::Pending, self::Cancelled, self::Failed, self::Expired => true,
        };
    }

    public function isFinal(): bool
    {
        return match ($this) {
            self::Completed, self::Cancelled, self::Failed, self::Expired, self::Refunded => true,
            self::Pending, self::Open => false,
        };
    }
}
