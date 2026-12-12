<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Sulu\Activity;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Yiggle\Hive\Form\Application\Admin\FormActivity;
use Yiggle\Hive\Form\Application\Admin\FormActivityLogInterface;
use Yiggle\Hive\Form\Application\Admin\FormActivityType;

/**
 * Collects the activity as a Sulu domain event; Sulu dispatches it to the activity log after the flush.
 *
 * @internal
 */
final readonly class SuluFormActivityLog implements FormActivityLogInterface
{
    public function __construct(
        private DomainEventCollectorInterface $events,
    ) {
    }

    #[\Override]
    public function record(FormActivity $activity): void
    {
        $this->events->collect(match ($activity->type) {
            FormActivityType::Created => new FormCreatedActivityEvent($activity->formUuid, $activity->formTitle, $activity->payload),
            FormActivityType::Modified => new FormModifiedActivityEvent($activity->formUuid, $activity->formTitle, $activity->payload),
            FormActivityType::Removed => new FormRemovedActivityEvent($activity->formUuid, $activity->formTitle),
            FormActivityType::Restored => new FormRestoredActivityEvent($activity->formUuid, $activity->formTitle),
        });
    }
}
