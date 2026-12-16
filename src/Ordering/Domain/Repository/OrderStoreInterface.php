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

    /**
     * Runs the change on the order reloaded under a row lock, in one transaction, so changes of one order made at the
     * same moment (a double click, two editors, a worker) run one after the other.
     *
     * @template T
     *
     * @param \Closure(Order): T $change
     *
     * @return T
     */
    public function exclusively(Order $order, \Closure $change): mixed;
}
