<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Application\Schedule;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * One schedule for every context, so a host runs a single scheduler worker.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface ScheduledTasksInterface
{
    public const string TAG = 'yiggle_hive.scheduled_tasks';

    /**
     * @return list<ScheduledTask>
     */
    public function tasks(): array;
}
