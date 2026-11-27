<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Activity;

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
