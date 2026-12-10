<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Payment;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\Hive\Commerce\Application\Discount\DiscountCodeHolds;
use Yiggle\Hive\Commerce\Application\Mail\PaymentMailTypes;
use Yiggle\Hive\Commerce\Application\Refund\OrderRefunds;
use Yiggle\Hive\Commerce\Domain\Event\OrderPaidEvent;
use Yiggle\Hive\Commerce\Domain\Mail\StatusMailType;
use Yiggle\Hive\Commerce\Domain\Model\OrderState;
use Yiggle\Hive\Commerce\Domain\Model\PaymentStatus;
use Yiggle\Hive\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Commerce\Domain\Repository\OrderRepositoryInterface;
use Yiggle\Hive\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\Hive\Mail\Application\Message\SendStatusMail;
use Yiggle\Hive\Submission\Application\Availability\SubmissionReservations;
use Yiggle\Hive\Submission\Application\Message\ProcessSubmission;
use Yiggle\Hive\Submission\Domain\Event\WizardSubmissionCompletedEvent;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\Hive\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

/**
 * Brings a payment up to date with its provider and applies what follows from the change: the submission completes,
 * the order follows, holds are released and the failed-payment mail is sent.
 *
 * @internal
 */
final readonly class PaymentStatusProcessor
{
    public function __construct(
        private WizardSubmissionRepositoryInterface $submissions,
        private PaymentProviderRegistryInterface $registry,
        private EventDispatcherInterface $events,
        private MessageBusInterface $bus,
        private SubmissionPaymentRepositoryInterface $payments,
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

        $payment = $this->payments->findByProviderReference($transactionId);
        if (! $payment) {
            return null;
        }

        if ($payment->getProvider() !== $providerAlias) {
            throw new PaymentProviderMismatch('The webhook provider does not match the payment provider.');
        }

        $provider = $this->registry->get($providerAlias);
        $newStatus = $provider->fetchStatus($transactionId);
        $oldStatus = $payment->getStatus();

        if ($newStatus === $oldStatus || ! $oldStatus->canTransitionTo($newStatus)) {
            // The provider also calls the webhook when a refund of a paid payment changes.
            $this->syncRefunds($payment);

            return $oldStatus;
        }
        // The webhook and the customer's return often arrive together; only the request that claims the change
        // completes the submission, so follow-ups (discount use, webhooks, mails) run once.
        if (! $this->payments->claimTransition($payment, $oldStatus, $newStatus)) {
            return $newStatus;
        }
        $payment->transitionTo($newStatus);
        $this->apply($payment, $oldStatus, $newStatus);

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

    private function apply(SubmissionPayment $payment, PaymentStatus $oldStatus, PaymentStatus $newStatus): void
    {
        $submission = $payment->getSubmission();
        // A cancelled submission stays cancelled, even when an old attempt is paid after all.
        $completes = $newStatus === PaymentStatus::Completed && ! $submission->getStatus()->isFinal();
        if ($completes) {
            $submission->setStatus(SubmissionStatus::Completed);
        }
        $isLatest = $this->payments->latestOf($submission) === $payment;
        // The order changes before the save, so the submission and its order are stored together.
        $order = $this->orders?->findBySubmission($submission);
        $orderPaid = $order !== null && $order->followPayment($newStatus, $isLatest, $this->clock->now()) && $order->getState() === OrderState::Paid;
        $this->submissions->save($submission);

        if ($orderPaid) {
            $this->events->dispatch(new OrderPaidEvent($order));
        }
        if ($order !== null && $newStatus === PaymentStatus::Refunded) {
            $this->refunds?->recordProviderRefund($order, $payment);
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

    private function complete(WizardSubmissionInterface $submission): void
    {
        $this->reservations?->confirm($submission);
        $this->events->dispatch(new WizardSubmissionCompletedEvent($submission->getForm(), $submission));
        $this->bus->dispatch(new ProcessSubmission($submission->getUuid()));
    }

    private function sendFailedMail(WizardSubmissionInterface $submission, PaymentStatus $oldStatus): void
    {
        $failed = StatusMailType::PaymentFailed;
        if (! $failed->appliesTo($oldStatus) && $this->mailTypes->appliesToSubmission($failed, $submission)
            && $submission->getForm()->getMailSettings()->getStatusMail($failed)->enabled) {
            $this->bus->dispatch(new SendStatusMail($submission->getUuid(), $failed->value));
        }
    }

    private function syncRefunds(SubmissionPayment $payment): void
    {
        if ($this->refunds === null || $payment->getStatus() !== PaymentStatus::Completed) {
            return;
        }
        $order = $this->orders?->findBySubmission($payment->getSubmission());
        if ($order !== null) {
            $this->refunds->sync($order);
        }
    }
}
