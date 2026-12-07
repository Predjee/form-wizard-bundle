<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\Hive\Commerce\Application\Admin\CommerceActivity;
use Yiggle\Hive\Commerce\Application\Admin\CommerceActivityLogInterface;
use Yiggle\Hive\Commerce\Application\Admin\Message\RefundOrderMessage;
use Yiggle\Hive\Commerce\Application\Refund\OrderRefunds;
use Yiggle\Hive\Commerce\Application\Refund\RefundNotPossible;
use Yiggle\Hive\Commerce\Domain\Model\Refund;
use Yiggle\Hive\Commerce\Domain\Repository\OrderRepositoryInterface;
use Yiggle\Hive\Commerce\Domain\Repository\RefundRepositoryInterface;
use Yiggle\Hive\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

/**
 * Refunds from the admin. The caller has checked the payment permission and the access to the form; a repeated
 * message with the same key returns the refund already made and logs no second activity.
 *
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class RefundOrderMessageHandler
{
    public function __construct(
        private WizardSubmissionRepositoryInterface $submissions,
        private OrderRepositoryInterface $orders,
        private RefundRepositoryInterface $refunds,
        private OrderRefunds $orderRefunds,
        private CommerceActivityLogInterface $activityLog,
    ) {
    }

    /**
     * @throws RefundNotPossible
     */
    public function __invoke(RefundOrderMessage $message): Refund
    {
        $submission = $this->submissions->findByUuid($message->submissionUuid);
        $order = $submission === null ? null : $this->orders->findBySubmission($submission);
        if ($order === null) {
            throw RefundNotPossible::because(RefundNotPossible::NOT_PAID);
        }

        // A retry after the provider could not be reached sends the same refund: that is still the first time it is made.
        $repeated = array_filter($this->refunds->forOrder($order), static fn (Refund $refund): bool => $refund->getIdempotencyKey() === $message->idempotencyKey
            && ($refund->getProviderReference() !== null || $refund->getStatus()->isFinal())) !== [];
        $refund = $this->orderRefunds->refund($order, $message->quantities, $message->idempotencyKey, $message->releasePlaces);
        if (! $repeated) {
            $this->activityLog->record(CommerceActivity::refunded($refund));
        }

        return $refund;
    }
}
