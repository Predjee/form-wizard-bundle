<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Model;

/**
 * An order on a form that collects no payment stays placed.
 *
 * @api
 */
enum OrderState: string
{
    case Placed = 'placed';
    case Paid = 'paid';
    case Cancelled = 'cancelled';
    case PartiallyRefunded = 'partially_refunded';
    case Refunded = 'refunded';

    /**
     * The seller settles it with the customer or the provider.
     */
    case ChargedBack = 'charged_back';

    /**
     * Money was received and part of it is still with the seller.
     */
    public function hasRefundableMoney(): bool
    {
        return \in_array($this, [self::Paid, self::PartiallyRefunded], true);
    }

    /**
     * Paid, and not taken back by the bank.
     */
    public function hasBeenPaid(): bool
    {
        return \in_array($this, [self::Paid, self::PartiallyRefunded, self::Refunded], true);
    }
}
