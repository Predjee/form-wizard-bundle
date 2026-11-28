<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Activity;

/**
 * @internal
 */
final class WizardFormRestoredActivityEvent extends WizardFormActivityEvent
{
    public function getEventType(): string
    {
        return 'restored';
    }
}
