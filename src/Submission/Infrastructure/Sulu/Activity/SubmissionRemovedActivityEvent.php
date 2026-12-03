<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Sulu\Activity;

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
