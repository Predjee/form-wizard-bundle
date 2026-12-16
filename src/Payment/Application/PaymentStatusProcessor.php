<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\Hive\Discount\Application\DiscountCodeHolds;
use Yiggle\Hive\Notification\Application\Mail\Message\SendStatusMail;
use Yiggle\Hive\Ordering\Application\Refund\OrderRefunds;
use Yiggle\Hive\Ordering\Domain\Event\ExtraPaymentReceivedEvent;
use Yiggle\Hive\Ordering\Domain\Event\OrderPaidEvent;
use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Ordering\Domain\Model\OrderState;
use Yiggle\Hive\Ordering\Domain\Repository\OrderRepositoryInterface;
use Yiggle\Hive\Payment\Application\Mail\PaymentMailTypes;
use Yiggle\Hive\Payment\Domain\Event\PaymentChargedBackEvent;
use Yiggle\Hive\Payment\Domain\Mail\StatusMailType;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Payment\Domain\Repository\SubmissionPaymentStoreInterface;
use Yiggle\Hive\Submission\Application\Availability\SubmissionReservations;
use Yiggle\Hive\Submission\Application\Message\ProcessSubmission;
use Yiggle\Hive\Submission\Domain\Event\SubmissionCompletedEvent;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;

/**
 * Brings a payment up to date with its provider and applies what follows from the change: the submission completes,
 * the order follows, holds are released and the failed-payment mail is sent. Money that went back at the provider,
 * by a refund or a chargeback, is recorded as well.
 *
 * @internal
 */
final readonly class PaymentStatusProcessor
{
    public function __construct(
        private SubmissionRepositoryInterface $submissions,
        private PaymentProviderRegistryInterface $registry,
        private EventDispatcherInterface $events,
        private MessageBusInterface $bus,
        private SubmissionPaymentStoreInterface $payments,
        private PaymentMailTypes $mailTypes,
        private ?DiscountCodeHolds $discountHolds = null,
        private ?OrderRepositoryInterface $orders = null,
        private ClockInterface $clock = new NativeClock(),
        private ?OrderRefunds $refunds = null,
        private ?SubmissionReservations $reservations = null,
    ) {
    }

    /**
     * Refreshes one payment attempt from its provider. A completed payment completes the submission; a failed,
     * expired or cancelled latest attempt leaves it awaiting payment so the customer can retry.
     *
     * @return PaymentStatus|null the payment status, or null for an unknown reference
     */
    public function processByTransactionId(string $providerAlias, string $transactionId): ?PaymentStatus
    {
        if ($transactionId === '') {
            return null;
        }

        $found = $this->payments->findByProviderReference($transactionId);
        if ($found === null) {
            return null;
        }
        $payment = SubmissionPayment::of($found);

        if ($payment->getProvider() !== $providerAlias) {
            throw new PaymentProviderMismatch('The webhook provider does not match the payment provider.');
        }

        $reported = $this->registry->get($providerAlias)->fetchPayment($transactionId);
        $newStatus = $reported->effectiveStatus();
        $oldStatus = $payment->getStatus();

        if ($newStatus === $oldStatus || ! $oldStatus->canTransitionTo($newStatus)) {
            // The provider also calls the webhook when money of a paid payment goes back.
            $this->followMoney($payment, $reported);

            return $oldStatus;
        }
        // The webhook and the customer's return often arrive together; only the request that claims the change
        // completes the submission, so follow-ups (discount use, webhooks, mails) run once.
        if (! $this->payments->claimTransition($payment, $oldStatus, $newStatus)) {
            return $newStatus;
        }
        $payment->transitionTo($newStatus, $this->clock->now());
        $this->apply($payment, $oldStatus, $newStatus, $reported);

        return $newStatus;
    }

    /**
     * @return PaymentStatus|null the latest payment's status, or null when the submission has no payment
     */
    public function processBySubmissionUuid(string $uuid): ?PaymentStatus
    {
        $submission = $this->submissions->findByUuid($uuid);
        $payment = $submission === null ? null : $this->payments->latestOf($submission);
        if ($payment === null) {
            return null;
        }

        $transactionId = $payment->getProviderReference();
        if (! $transactionId) {
            return $payment->getStatus();
        }

        return $this->processByTransactionId($payment->getProvider(), $transactionId);
    }

    private function apply(SubmissionPayment $payment, PaymentStatus $oldStatus, PaymentStatus $newStatus, ProviderPayment $reported): void
    {
        $submission = $payment->getSubmission();
        $chargedBack = $newStatus === PaymentStatus::ChargedBack;
        if ($chargedBack) {
            $payment->recordChargeback($reported->chargedBackMinor, $this->clock->now());
            // Someone has to settle a chargeback, so it shows under "To do" again.
            if ($submission->getForm()->followsUpSubmissions()) {
                $submission->markUnhandled();
            }
        }
        // A cancelled submission stays cancelled, even when an old attempt is paid after all.
        $completes = $newStatus === PaymentStatus::Completed && ! $submission->getStatus()->isFinal();
        if ($completes) {
            $submission->complete();
        }
        $isLatest = $this->payments->latestOf($submission) === $payment;
        // The order changes before the save, so the submission and its order are stored together.
        $order = $this->orders?->findBySubmission($submission);
        $orderPaid = $order !== null && Order::of($order)->followPayment($payment, $isLatest, $this->clock->now()) && $order->getState() === OrderState::Paid;
        $this->submissions->save($submission);

        if ($orderPaid) {
            $this->events->dispatch(new OrderPaidEvent($order));
        }
        if ($order !== null && $newStatus === PaymentStatus::Completed && ! $order->keeps($payment)) {
            $this->events->dispatch(new ExtraPaymentReceivedEvent($order, $payment));
        }
        if ($order !== null && $newStatus === PaymentStatus::Refunded) {
            $this->refunds?->recordProviderRefund($order, $payment);
        }
        if ($chargedBack) {
            $this->events->dispatch(new PaymentChargedBackEvent($submission->getForm(), $submission, $payment));
        }
        if ($completes) {
            $this->complete($submission);
        }
        if ($isLatest && \in_array($newStatus, [PaymentStatus::Failed, PaymentStatus::Expired, PaymentStatus::Cancelled], true)) {
            $this->discountHolds?->release($submission->getData());
            $this->reservations?->release($submission);
            $this->sendFailedMail($submission, $oldStatus);
        }
    }

    private function complete(SubmissionInterface $submission): void
    {
        $this->reservations?->confirm($submission);
        $this->events->dispatch(new SubmissionCompletedEvent($submission->getForm(), $submission));
        $this->bus->dispatch(new ProcessSubmission($submission->getUuid()));
    }

    private function sendFailedMail(SubmissionInterface $submission, PaymentStatus $oldStatus): void
    {
        $failed = StatusMailType::PaymentFailed;
        if (! $failed->appliesTo($oldStatus) && $this->mailTypes->appliesToSubmission($failed, $submission)
            && $submission->getForm()->getMailSettings()->getStatusMail($failed)->enabled) {
            $this->bus->dispatch(new SendStatusMail($submission->getUuid(), $failed->value));
        }
    }

    /**
     * A paid payment keeps its status while part of it is refunded at the provider, and a charged-back one while the
     * bank takes more of it.
     */
    private function followMoney(SubmissionPayment $payment, ProviderPayment $reported): void
    {
        $status = $payment->getStatus();
        if ($status === PaymentStatus::ChargedBack) {
            if ($payment->recordChargeback($reported->chargedBackMinor, $this->clock->now())) {
                $this->submissions->save($payment->getSubmission());
            }

            return;
        }
        if ($this->refunds === null || $status !== PaymentStatus::Completed) {
            return;
        }
        $order = $this->orders?->findBySubmission($payment->getSubmission());
        if ($order === null) {
            return;
        }
        if ($reported->refundedMinor > 0) {
            $this->refunds->recordProviderRefund($order, $payment, $reported->refundedMinor);

            return;
        }
        $this->refunds->sync($order);
    }
}
