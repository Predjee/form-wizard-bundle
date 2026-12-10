<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Order;

use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;

/**
 * @internal
 */
interface OrdersOfSubmissionsInterface
{
    /**
     * One query for a whole batch, lines included, so a large export does not load the orders one by one.
     *
     * @param list<string> $submissionUuids
     *
     * @return array<string, OrderInterface> keyed by submission uuid; submissions without an order are left out
     */
    public function ordersOf(array $submissionUuids): array;
}
