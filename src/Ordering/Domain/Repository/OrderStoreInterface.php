<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Repository;

use Yiggle\Hive\Ordering\Domain\Model\Order;

/**
 * The orders as the bundle places them.
 *
 * @internal
 */
interface OrderStoreInterface extends OrderRepositoryInterface
{
    /**
     * Persists a new order with its lines; the caller flushes (saving the submission flushes it too).
     */
    public function add(Order $order): void;
}
