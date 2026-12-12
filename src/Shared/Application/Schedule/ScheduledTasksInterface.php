<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Application\Schedule;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Adds tasks to the one `yiggle_hive` schedule, so a host runs a single scheduler worker for every context.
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
