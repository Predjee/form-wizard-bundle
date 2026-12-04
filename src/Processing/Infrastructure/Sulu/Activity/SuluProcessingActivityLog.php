<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Processing\Infrastructure\Sulu\Activity;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Yiggle\FormWizardBundle\Processing\Application\Admin\ProcessingActivityLogInterface;

/**
 * @internal
 */
final readonly class SuluProcessingActivityLog implements ProcessingActivityLogInterface
{
    public function __construct(
        private DomainEventCollectorInterface $events,
    ) {
    }

    #[\Override]
    public function failedMessageRemoved(string $messageId): void
    {
        $this->events->collect(new FailedMessageRemovedActivityEvent($messageId));
        // Removing from a messenger transport flushes no entity manager, so Sulu's post-flush dispatch never runs.
        $this->events->dispatch();
    }
}
