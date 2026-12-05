<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceActivity;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceActivityLogInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Message\RefundOrderMessage;
use Yiggle\FormWizardBundle\Commerce\Application\Refund\OrderRefunds;
use Yiggle\FormWizardBundle\Commerce\Application\Refund\RefundNotPossible;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Refund;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\OrderRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\RefundRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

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
