<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Event;

use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;

/**
 * A submission with prices was placed and its order stored. Dispatched synchronously once per order, after the
 * submission's created event.
 *
 * @api
 * @experimental
 */
final readonly class OrderPlacedEvent
{
    public function __construct(
        public OrderInterface $order,
    ) {
    }
}
