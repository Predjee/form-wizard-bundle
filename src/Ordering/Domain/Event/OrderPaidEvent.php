<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Event;

use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;

/**
 * A completed payment paid the order. Dispatched synchronously once per order, after the state is stored.
 *
 * @api
 * @experimental
 */
final readonly class OrderPaidEvent
{
    public function __construct(
        public OrderInterface $order,
    ) {
    }
}
