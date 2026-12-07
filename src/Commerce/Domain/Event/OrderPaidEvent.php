<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Domain\Event;

use Yiggle\Hive\Commerce\Domain\Model\Order;

/**
 * A completed payment paid the order. Dispatched synchronously once per order, after the state is stored.
 *
 * @api
 */
final readonly class OrderPaidEvent
{
    public function __construct(
        public Order $order,
    ) {
    }
}
