<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\Hive\Ordering\Application\Admin\Message\RefundExtraPaymentMessage;
use Yiggle\Hive\Ordering\Application\Admin\OrderingActivity;
use Yiggle\Hive\Ordering\Application\Admin\OrderingActivityLogInterface;
use Yiggle\Hive\Ordering\Application\ExtraPayment\ExtraPaymentsInterface;
use Yiggle\Hive\Ordering\Application\Refund\OrderRefunds;
use Yiggle\Hive\Ordering\Application\Refund\RefundNotPossible;
use Yiggle\Hive\Ordering\Domain\Model\RefundInterface;
use Yiggle\Hive\Ordering\Domain\Repository\OrderRepositoryInterface;
use Yiggle\Hive\Ordering\Domain\Repository\RefundRepositoryInterface;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;

/**
 * Sends an extra payment back from the admin. The caller has checked the payment permission and the access to the
 * form; a repeated message with the same key returns the refund already made and logs no second activity.
 *
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class RefundExtraPaymentMessageHandler
{
    public function __construct(
        private SubmissionRepositoryInterface $submissions,
        private OrderRepositoryInterface $orders,
        private RefundRepositoryInterface $refunds,
        private ExtraPaymentsInterface $extraPayments,
        private OrderRefunds $orderRefunds,
        private OrderingActivityLogInterface $activityLog,
    ) {
    }

    /**
     * @throws RefundNotPossible
     */
    public function __invoke(RefundExtraPaymentMessage $message): RefundInterface
    {
        $submission = $this->submissions->findByUuid($message->submissionUuid);
        $order = $submission === null ? null : $this->orders->findBySubmission($submission);
        if ($order === null) {
            throw RefundNotPossible::because(RefundNotPossible::NOT_EXTRA);
        }

        $payment = null;
        foreach ($this->refunds->forOrder($order) as $made) {
            if ($made->getIdempotencyKey() !== $message->idempotencyKey || $made->getPayment()->getId() !== $message->paymentId) {
                continue;
            }
            if ($made->getProviderReference() !== null || $made->getStatus()->isFinal()) {
                return $made;
            }
            // Never reached the provider: sending it now is still the first time it is made.
            $payment = $made->getPayment();
        }
        $payment ??= $this->extraPayment($message);

        $refund = $this->orderRefunds->refundExtraPayment($order, $payment, $message->idempotencyKey);
        $this->activityLog->record(OrderingActivity::refunded($refund));

        return $refund;
    }

    /**
     * @throws RefundNotPossible
     */
    private function extraPayment(RefundExtraPaymentMessage $message): SubmissionPaymentInterface
    {
        foreach ($this->extraPayments->ofSubmissions([$message->submissionUuid])[$message->submissionUuid] ?? [] as $payment) {
            if ($payment->getId() === $message->paymentId) {
                return $payment;
            }
        }

        throw RefundNotPossible::because(RefundNotPossible::NOT_EXTRA);
    }
}
