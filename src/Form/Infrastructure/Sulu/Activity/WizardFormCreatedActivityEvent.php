<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Activity;

/**
 * @internal
 */
final class WizardFormCreatedActivityEvent extends WizardFormActivityEvent
{
    public function getEventType(): string
    {
        return 'created';
    }
}
