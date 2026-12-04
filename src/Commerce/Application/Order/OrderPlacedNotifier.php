<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Order;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Event\OrderPlacedEvent;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\OrderRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Event\WizardSubmissionCreatedEvent;

/**
 * The order is stored with its submission; it counts as placed once the submission is.
 *
 * @internal
 */
#[AsEventListener(event: WizardSubmissionCreatedEvent::class)]
final readonly class OrderPlacedNotifier
{
    public function __construct(
        private OrderRepositoryInterface $orders,
        private EventDispatcherInterface $events,
    ) {
    }

    public function __invoke(WizardSubmissionCreatedEvent $event): void
    {
        $order = $this->orders->findBySubmission($event->submission);
        if ($order !== null) {
            $this->events->dispatch(new OrderPlacedEvent($order));
        }
    }
}
