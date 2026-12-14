<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Invoice;

use Psr\Log\LoggerInterface;
use Yiggle\Hive\Ordering\Domain\Model\Refund;
use Yiggle\Hive\Ordering\Domain\Model\RefundStatus;
use Yiggle\Hive\Ordering\Domain\Repository\OrderStoreInterface;
use Yiggle\Hive\Ordering\Domain\Repository\RefundRepositoryInterface;

/**
 * Issues the invoices that paid orders missed, each followed by the credit notes of the refunds made since, in the
 * order they were made. Running it again issues nothing twice.
 *
 * @internal
 */
final readonly class MissedInvoices
{
    public function __construct(
        private OrdersOwedAnInvoiceInterface $orders,
        private InvoiceIssuer $issuer,
        private RefundRepositoryInterface $refunds,
        private LoggerInterface $logger,
        private OrderStoreInterface $store,
    ) {
    }

    public function count(): int
    {
        return $this->orders->countWithoutInvoice();
    }

    /**
     * @return int the number of invoices issued; an order that fails is logged and stays missed
     */
    public function issue(): int
    {
        $issued = 0;
        foreach ($this->orders->withoutInvoice() as $order) {
            try {
                // Under the order's lock, so an editor taking back a payment at this moment never leaves it invoiced.
                if ($this->store->exclusively($order, $this->issuer->missedInvoice(...)) === null) {
                    continue;
                }
                ++$issued;
                foreach ($this->refunds->forOrder($order) as $refund) {
                    if ($refund->getStatus() === RefundStatus::Refunded && ! $refund->isOfExtraPayment()) {
                        $this->issuer->creditNote($order, Refund::of($refund)->creditNoteKey(), $refund);
                    }
                }
            } catch (\Throwable $exception) {
                $this->logger->critical('The missed invoice of order {order} could not be issued.', [
                    'order' => $order->getId(),
                    'exception' => $exception,
                ]);
            }
        }

        return $issued;
    }
}
