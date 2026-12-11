<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Sulu\Activity;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionActivity;
use Yiggle\Hive\Submission\Application\Admin\SubmissionActivityLogInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionActivityType;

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
            SubmissionActivityType::Cancelled => new SubmissionCancelledActivityEvent($activity->submissionUuid, $activity->formTitle),
            SubmissionActivityType::Removed => new SubmissionRemovedActivityEvent($activity->submissionUuid, $activity->formTitle),
        });
    }
}
