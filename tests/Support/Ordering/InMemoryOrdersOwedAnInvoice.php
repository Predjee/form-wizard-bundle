<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Ordering;

use Yiggle\Hive\Ordering\Application\Invoice\OrdersOwedAnInvoiceInterface;
use Yiggle\Hive\Ordering\Domain\Model\Invoice;
use Yiggle\Hive\Ordering\Domain\Model\Order;

final class InMemoryOrdersOwedAnInvoice implements OrdersOwedAnInvoiceInterface
{
    /**
     * @var array<string, Order>
     */
    public array $saved = [];

    public function __construct(
        private readonly InMemoryInvoices $invoices,
    ) {
    }

    #[\Override]
    public function save(Order $order): void
    {
        $this->saved[$order->getId()] = $order;
    }

    #[\Override]
    public function withoutInvoice(): array
    {
        return array_values(array_filter(
            $this->saved,
            fn (Order $order): bool => $order->owesInvoice()
                && $order->getState()->hasBeenPaid()
                && $this->invoices->findByIssueKey($order, Invoice::INVOICE_KEY) === null,
        ));
    }

    #[\Override]
    public function countWithoutInvoice(): int
    {
        return \count($this->withoutInvoice());
    }
}
