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

    /**
     * The customer's bank took the money of a paid payment back.
     */
    case ChargedBack = 'charged_back';

    public function canTransitionTo(self $status): bool
    {
        return match ($this) {
            self::Completed => \in_array($status, [self::Completed, self::Refunded, self::ChargedBack], true),
            self::Refunded => \in_array($status, [self::Refunded, self::ChargedBack], true),
            self::ChargedBack => $status === self::ChargedBack,
            self::Open, self::Pending, self::Cancelled, self::Failed, self::Expired => $status !== self::ChargedBack,
        };
    }

    public function isFinal(): bool
    {
        return match ($this) {
            self::Completed, self::Cancelled, self::Failed, self::Expired, self::Refunded, self::ChargedBack => true,
            self::Pending, self::Open => false,
        };
    }
}
