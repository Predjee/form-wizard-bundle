<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\OfflinePayment;

use Psr\Clock\ClockInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\Hive\Ordering\Domain\Event\OrderPaidEvent;
use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;
use Yiggle\Hive\Ordering\Domain\Model\OrderState;
use Yiggle\Hive\Ordering\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\Hive\Ordering\Domain\Repository\OrderStoreInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Payment\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;

/**
 * Money paid in cash or by transfer, recorded by an editor once it came in. Only an order of a form paid outside the
 * site that never had an online payment qualifies; the order is stored before `OrderPaidEvent`, so an invoice follows
 * as it does for an online payment.
 *
 * @internal
 */
final readonly class OfflinePayments
{
    public function __construct(
        private FormPaymentSettingsRepositoryInterface $paymentSettings,
        private SubmissionPaymentRepositoryInterface $payments,
        private InvoiceRepositoryInterface $invoices,
        private SubmissionRepositoryInterface $submissions,
        private EventDispatcherInterface $events,
        private ClockInterface $clock,
        private OrderStoreInterface $orders,
    ) {
    }

    /**
     * Whether the order is paid outside the site, so only an editor can say the money came in.
     */
    public function isOffline(OrderInterface $order): bool
    {
        $submission = $order->getSubmission();

        return $this->paymentSettings->settingsFor($submission->getForm())->getPaymentMode() === PaymentMode::Offline
            && $this->payments->latestOf($submission) === null;
    }

    public function canReceive(OrderInterface $order): bool
    {
        return $this->isOffline($order)
            && $order->getState() === OrderState::Placed
            && $order->getSubmission()->getStatus() === SubmissionStatus::Completed;
    }

    /**
     * Only before anything followed from the payment: no invoice and no refund.
     */
    public function canUndo(OrderInterface $order): bool
    {
        return $this->isOffline($order)
            && $order->getState() === OrderState::Paid
            && $this->invoices->forOrder($order) === [];
    }

    /**
     * @return bool whether the order became paid; false when it was paid already
     *
     * @throws OfflinePaymentNotPossible
     */
    public function receive(OrderInterface $order, \DateTimeImmutable $day): bool
    {
        return $this->orders->exclusively(Order::of($order), fn (Order $locked): bool => $this->receiveLocked($locked, $day));
    }

    /**
     * @return bool whether the payment was taken back; false when the order was not paid
     *
     * @throws OfflinePaymentNotPossible
     */
    public function undo(OrderInterface $order): bool
    {
        return $this->orders->exclusively(Order::of($order), $this->undoLocked(...));
    }

    /**
     * @throws OfflinePaymentNotPossible
     */
    private function receiveLocked(Order $order, \DateTimeImmutable $day): bool
    {
        if (! $this->isOffline($order)) {
            throw OfflinePaymentNotPossible::because(OfflinePaymentNotPossible::NOT_OFFLINE);
        }
        if ($order->getState() === OrderState::Paid) {
            return false;
        }
        if (! $this->canReceive($order)) {
            throw OfflinePaymentNotPossible::because(OfflinePaymentNotPossible::NOT_OPEN);
        }
        $now = $this->clock->now();
        if (! $order->canReceivePaymentOn($day, $now)) {
            throw OfflinePaymentNotPossible::because(OfflinePaymentNotPossible::WRONG_DAY);
        }

        $order->receivePayment($day, $now);
        $this->submissions->save($order->getSubmission());
        $this->events->dispatch(new OrderPaidEvent($order));

        return true;
    }

    /**
     * @throws OfflinePaymentNotPossible
     */
    private function undoLocked(Order $order): bool
    {
        if (! $this->isOffline($order)) {
            throw OfflinePaymentNotPossible::because(OfflinePaymentNotPossible::NOT_OFFLINE);
        }
        if ($order->getState() === OrderState::Placed) {
            return false;
        }
        if ($order->getState() !== OrderState::Paid) {
            throw OfflinePaymentNotPossible::because(OfflinePaymentNotPossible::NOT_OPEN);
        }
        if (! $this->canUndo($order)) {
            throw OfflinePaymentNotPossible::because(OfflinePaymentNotPossible::INVOICED);
        }

        $order->undoReceivedPayment();
        $this->submissions->save($order->getSubmission());

        return true;
    }
}
