<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Shared;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Bundle\ActivityBundle\Domain\Event\DomainEvent;

/**
 * The test kernel does not load it.
 */
final class RecordingDomainEventCollector implements DomainEventCollectorInterface
{
    /**
     * @var list<DomainEvent>
     */
    public array $collected = [];

    public function collect(DomainEvent $domainEvent): void
    {
        $this->collected[] = $domainEvent;
    }

    public function clear(): void
    {
    }

    public function dispatch(): void
    {
    }
}
