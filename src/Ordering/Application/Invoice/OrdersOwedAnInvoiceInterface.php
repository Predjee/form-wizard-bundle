<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Invoice;

use Yiggle\Hive\Ordering\Domain\Model\Order;

/**
 * Paid orders that are owed an invoice, and those of them that did not get it.
 *
 * @internal
 */
interface OrdersOwedAnInvoiceInterface
{
    /**
     * Stores the order now, so what it is owed outlives an invoice that cannot be issued.
     */
    public function save(Order $order): void;

    /**
     * @return list<Order> orders still paid, refunded or partially refunded that are owed an invoice and have none,
     *                     paid first first
     */
    public function withoutInvoice(): array;

    public function countWithoutInvoice(): int;
}
