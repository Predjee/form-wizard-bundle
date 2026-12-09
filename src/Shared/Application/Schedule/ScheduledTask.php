<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Application\Schedule;

/**
 * A message the `yiggle_hive` schedule dispatches when its cron expression is due.
 *
 * @internal
 */
final readonly class ScheduledTask
{
    public function __construct(
        public string $cron,
        public object $message,
    ) {
    }
}
