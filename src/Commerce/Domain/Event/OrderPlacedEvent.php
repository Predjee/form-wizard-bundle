<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Domain\Event;

use Yiggle\Hive\Commerce\Domain\Model\Order;

/**
 * A submission with prices was placed and its order stored. Dispatched synchronously once per order, after the
 * submission's created event.
 *
 * @api
 */
final readonly class OrderPlacedEvent
{
    public function __construct(
        public Order $order,
    ) {
    }
}
