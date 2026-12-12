<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Sulu\Activity;

/**
 * @internal
 */
final class SubmissionModifiedActivityEvent extends SubmissionActivityEvent
{
    public function getEventType(): string
    {
        return 'modified';
    }
}
