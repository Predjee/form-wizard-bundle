<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Sulu\Activity;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionActivity;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionActivityLogInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionActivityType;

/**
 * Collects the activity as a Sulu domain event; Sulu dispatches it to the activity log after the flush.
 *
 * @internal
 */
final readonly class SuluSubmissionActivityLog implements SubmissionActivityLogInterface
{
    public function __construct(
        private DomainEventCollectorInterface $events,
    ) {
    }

    #[\Override]
    public function record(SubmissionActivity $activity): void
    {
        $this->events->collect(match ($activity->type) {
            SubmissionActivityType::Modified => new SubmissionModifiedActivityEvent($activity->submissionUuid, $activity->formTitle),
            SubmissionActivityType::Removed => new SubmissionRemovedActivityEvent($activity->submissionUuid, $activity->formTitle),
        });
    }
}
