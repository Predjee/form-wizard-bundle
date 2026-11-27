<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Shared;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Bundle\ActivityBundle\Domain\Event\DomainEvent;

/**
 * Stands in for Sulu's activity collector, which the test kernel does not load.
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
