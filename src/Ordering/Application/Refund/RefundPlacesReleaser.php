<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Refund;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Yiggle\Hive\Ordering\Domain\Event\OrderRefundedEvent;
use Yiggle\Hive\Ordering\Domain\Model\Refund;
use Yiggle\Hive\Submission\Application\Availability\SubmissionReservations;

/**
 * Gives the places of a refunded submission to someone else, when the editor asked for it in the refund dialog.
 * Runs once the provider confirms the refund, not when it is asked.
 *
 * @internal
 */
final readonly class RefundPlacesReleaser
{
    public function __construct(
        private SubmissionReservations $reservations,
    ) {
    }

    #[AsEventListener]
    public function __invoke(OrderRefundedEvent $event): void
    {
        if ($event->refund !== null && Refund::of($event->refund)->releasesPlaces()) {
            $this->reservations->release($event->order->getSubmission());
        }
    }
}
