<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Invoice;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\Hive\Ordering\Application\Invoice\Message\IssueMissedInvoices;
use Yiggle\Hive\Ordering\Domain\Event\BusinessDetailsCompletedEvent;

/**
 * Once the business details are complete, the invoices missed while one was lacking are issued by the queue, not by
 * the editor's save.
 *
 * @internal
 */
final readonly class IssueMissedInvoicesOnBusinessDetails
{
    public function __construct(
        private MessageBusInterface $bus,
    ) {
    }

    #[AsEventListener(event: BusinessDetailsCompletedEvent::class)]
    public function __invoke(): void
    {
        $this->bus->dispatch(new IssueMissedInvoices());
    }
}
