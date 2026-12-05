<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Invoice;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Yiggle\FormWizardBundle\Commerce\Domain\Event\OrderPaidEvent;
use Yiggle\FormWizardBundle\Commerce\Domain\Event\OrderRefundedEvent;

/**
 * Issues the invoice when an order is paid and the credit note when it is refunded. The payment is already stored,
 * so a failure here is logged and never undoes it.
 *
 * @internal
 */
final readonly class IssueInvoiceOnPayment
{
    public function __construct(
        private InvoiceIssuer $issuer,
        private LoggerInterface $logger,
    ) {
    }

    #[AsEventListener]
    public function onPaid(OrderPaidEvent $event): void
    {
        try {
            $this->issuer->invoice($event->order);
        } catch (\Throwable $exception) {
            $this->logger->critical('The invoice of order {order} could not be issued.', [
                'order' => $event->order->getId(),
                'exception' => $exception,
            ]);
        }
    }

    #[AsEventListener]
    public function onRefunded(OrderRefundedEvent $event): void
    {
        try {
            $this->issuer->creditNote($event->order, $event->refundKey, $event->refund);
        } catch (\Throwable $exception) {
            $this->logger->critical('The credit note of order {order} could not be issued.', [
                'order' => $event->order->getId(),
                'exception' => $exception,
            ]);
        }
    }
}
