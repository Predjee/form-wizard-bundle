<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\Hive\Ordering\Application\Admin\Message\ReceiveOfflinePaymentMessage;
use Yiggle\Hive\Ordering\Application\Admin\OrderingActivity;
use Yiggle\Hive\Ordering\Application\Admin\OrderingActivityLogInterface;
use Yiggle\Hive\Ordering\Application\OfflinePayment\OfflinePaymentNotPossible;
use Yiggle\Hive\Ordering\Application\OfflinePayment\OfflinePayments;
use Yiggle\Hive\Ordering\Domain\Repository\OrderRepositoryInterface;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;

/**
 * The caller has checked the permissions and the access to the form. A second message for a paid order changes
 * nothing and logs no second activity.
 *
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class ReceiveOfflinePaymentMessageHandler
{
    public function __construct(
        private SubmissionRepositoryInterface $submissions,
        private OrderRepositoryInterface $orders,
        private OfflinePayments $offlinePayments,
        private OrderingActivityLogInterface $activityLog,
    ) {
    }

    /**
     * @return bool whether the order became paid
     *
     * @throws OfflinePaymentNotPossible
     */
    public function __invoke(ReceiveOfflinePaymentMessage $message): bool
    {
        $submission = $this->submissions->findByUuid($message->submissionUuid);
        $order = $submission === null ? null : $this->orders->findBySubmission($submission);
        if ($order === null) {
            throw OfflinePaymentNotPossible::because(OfflinePaymentNotPossible::NOT_OFFLINE);
        }

        $received = $this->offlinePayments->receive($order, $message->receivedOn);
        if ($received) {
            $this->activityLog->record(OrderingActivity::paymentReceived($order, $message->receivedOn));
        }

        return $received;
    }
}
