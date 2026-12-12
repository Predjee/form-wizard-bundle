<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Sulu\Activity;

/**
 * @internal
 */
final class SubmissionRemovedActivityEvent extends SubmissionActivityEvent
{
    public function getEventType(): string
    {
        return 'removed';
    }
}
