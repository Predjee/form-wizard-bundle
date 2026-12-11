<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Event;

use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;
use Yiggle\Hive\Ordering\Domain\Model\RefundInterface;

/**
 * Money of the order went back to the customer: all of it or part of it. Dispatched synchronously once per refund,
 * when the payment provider confirms it; `refundKey` identifies that refund and `refund` holds its lines and amount.
 *
 * @api
 * @experimental
 */
final readonly class OrderRefundedEvent
{
    public function __construct(
        public OrderInterface $order,
        public string $refundKey,
        public ?RefundInterface $refund = null,
    ) {
    }
}
