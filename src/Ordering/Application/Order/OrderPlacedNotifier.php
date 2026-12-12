<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Order;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\Hive\Ordering\Domain\Event\OrderPlacedEvent;
use Yiggle\Hive\Ordering\Domain\Repository\OrderRepositoryInterface;
use Yiggle\Hive\Submission\Domain\Event\SubmissionCreatedEvent;

/**
 * The order is stored with its submission; it counts as placed once the submission is.
 *
 * @internal
 */
#[AsEventListener(event: SubmissionCreatedEvent::class)]
final readonly class OrderPlacedNotifier
{
    public function __construct(
        private OrderRepositoryInterface $orders,
        private EventDispatcherInterface $events,
    ) {
    }

    public function __invoke(SubmissionCreatedEvent $event): void
    {
        $order = $this->orders->findBySubmission($event->submission);
        if ($order !== null) {
            $this->events->dispatch(new OrderPlacedEvent($order));
        }
    }
}
