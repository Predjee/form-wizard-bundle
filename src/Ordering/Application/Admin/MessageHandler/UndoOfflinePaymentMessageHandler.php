<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\Hive\Ordering\Application\Admin\Message\UndoOfflinePaymentMessage;
use Yiggle\Hive\Ordering\Application\Admin\OrderingActivity;
use Yiggle\Hive\Ordering\Application\Admin\OrderingActivityLogInterface;
use Yiggle\Hive\Ordering\Application\OfflinePayment\OfflinePaymentNotPossible;
use Yiggle\Hive\Ordering\Application\OfflinePayment\OfflinePayments;
use Yiggle\Hive\Ordering\Domain\Repository\OrderRepositoryInterface;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;

/**
 * The caller has checked the permissions and the access to the form.
 *
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class UndoOfflinePaymentMessageHandler
{
    public function __construct(
        private SubmissionRepositoryInterface $submissions,
        private OrderRepositoryInterface $orders,
        private OfflinePayments $offlinePayments,
        private OrderingActivityLogInterface $activityLog,
    ) {
    }

    /**
     * @return bool whether the payment was taken back
     *
     * @throws OfflinePaymentNotPossible
     */
    public function __invoke(UndoOfflinePaymentMessage $message): bool
    {
        $submission = $this->submissions->findByUuid($message->submissionUuid);
        $order = $submission === null ? null : $this->orders->findBySubmission($submission);
        if ($order === null) {
            throw OfflinePaymentNotPossible::because(OfflinePaymentNotPossible::NOT_OFFLINE);
        }

        $undone = $this->offlinePayments->undo($order);
        if ($undone) {
            $this->activityLog->record(OrderingActivity::paymentReceiptUndone($order));
        }

        return $undone;
    }
}
