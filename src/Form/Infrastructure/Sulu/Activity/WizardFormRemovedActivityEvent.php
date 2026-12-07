<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Sulu\Activity;

/**
 * @internal
 */
final class WizardFormRemovedActivityEvent extends WizardFormActivityEvent
{
    public function getEventType(): string
    {
        return 'removed';
    }
}
