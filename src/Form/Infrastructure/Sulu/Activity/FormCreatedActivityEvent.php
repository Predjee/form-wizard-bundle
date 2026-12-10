<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Sulu\Activity;

/**
 * @internal
 */
final class FormCreatedActivityEvent extends FormActivityEvent
{
    public function getEventType(): string
    {
        return 'created';
    }
}
