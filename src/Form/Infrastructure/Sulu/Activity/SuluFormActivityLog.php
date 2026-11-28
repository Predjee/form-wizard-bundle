<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Activity;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormActivity;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormActivityLogInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormActivityType;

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
            FormActivityType::Created => new WizardFormCreatedActivityEvent($activity->formUuid, $activity->formTitle, $activity->payload),
            FormActivityType::Modified => new WizardFormModifiedActivityEvent($activity->formUuid, $activity->formTitle, $activity->payload),
            FormActivityType::Removed => new WizardFormRemovedActivityEvent($activity->formUuid, $activity->formTitle),
            FormActivityType::Restored => new WizardFormRestoredActivityEvent($activity->formUuid, $activity->formTitle),
        });
    }
}
