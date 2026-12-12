<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Sulu\Activity;

/**
 * @internal
 */
final class FormRestoredActivityEvent extends FormActivityEvent
{
    public function getEventType(): string
    {
        return 'restored';
    }
}
