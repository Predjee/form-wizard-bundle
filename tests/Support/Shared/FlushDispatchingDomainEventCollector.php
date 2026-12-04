<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Shared;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Bundle\ActivityBundle\Domain\Event\DomainEvent;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Dispatches collected activity under its class name after each flush, as Sulu's activity bundle does, so listeners on
 * a specific activity event run in tests.
 */
final class FlushDispatchingDomainEventCollector implements DomainEventCollectorInterface
{
    /**
     * @var list<DomainEvent>
     */
    private array $pending = [];

    public function __construct(
        private readonly EventDispatcherInterface $dispatcher,
    ) {
    }

    public function collect(DomainEvent $domainEvent): void
    {
        $this->pending[] = $domainEvent;
    }

    public function clear(): void
    {
        $this->pending = [];
    }

    public function postFlush(): void
    {
        $this->dispatch();
    }

    public function dispatch(): void
    {
        $events = $this->pending;
        $this->pending = [];

        foreach ($events as $event) {
            $this->dispatcher->dispatch($event);
        }
    }
}
