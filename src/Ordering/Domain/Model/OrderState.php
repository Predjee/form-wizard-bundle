<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Model;

/**
 * Where an order stands with its payment and refunds. An order on a form that collects no payment stays placed.
 *
 * @api
 * @experimental
 */
enum OrderState: string
{
    case Placed = 'placed';
    case Paid = 'paid';
    case Cancelled = 'cancelled';
    case PartiallyRefunded = 'partially_refunded';
    case Refunded = 'refunded';

    /**
     * The customer's bank took the payment back; the seller settles it with the customer or the provider.
     */
    case ChargedBack = 'charged_back';

    /**
     * Whether money was received for the order and part of it is still with the seller.
     */
    public function hasRefundableMoney(): bool
    {
        return \in_array($this, [self::Paid, self::PartiallyRefunded], true);
    }

    /**
     * Whether the order was paid and its payment was not taken back by the bank.
     */
    public function hasBeenPaid(): bool
    {
        return \in_array($this, [self::Paid, self::PartiallyRefunded, self::Refunded], true);
    }
}
