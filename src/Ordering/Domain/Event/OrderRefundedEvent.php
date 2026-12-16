<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Event;

use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;
use Yiggle\Hive\Ordering\Domain\Model\RefundInterface;

/**
 * All of it or part of it. Dispatched synchronously once per refund, when the payment provider confirms it.
 *
 * @api
 */
final readonly class OrderRefundedEvent
{
    public function __construct(
        public OrderInterface $order,
        public string $refundKey,
        public RefundInterface $refund,
    ) {
    }
}
