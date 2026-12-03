<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Sulu\Activity;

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
