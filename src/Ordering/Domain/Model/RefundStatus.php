<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Model;

/**
 * Where a refund stands at the payment provider. A pending refund still counts against what is left to refund, so
 * the same money is never sent back twice.
 *
 * @api
 * @experimental
 */
enum RefundStatus: string
{
    case Pending = 'pending';
    case Refunded = 'refunded';
    case Failed = 'failed';

    public function isFinal(): bool
    {
        return $this !== self::Pending;
    }
}
