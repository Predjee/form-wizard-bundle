<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Sulu\Activity;

/**
 * @internal
 */
final class WizardFormModifiedActivityEvent extends WizardFormActivityEvent
{
    public function getEventType(): string
    {
        return 'modified';
    }
}
