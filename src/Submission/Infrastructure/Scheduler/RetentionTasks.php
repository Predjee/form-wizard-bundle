<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Scheduler;

use Yiggle\Hive\Shared\Application\Schedule\ScheduledTask;
use Yiggle\Hive\Shared\Application\Schedule\ScheduledTasksInterface;
use Yiggle\Hive\Submission\Application\Message\PurgeExpiredSubmissions;

/**
 * @internal
 */
final readonly class RetentionTasks implements ScheduledTasksInterface
{
    #[\Override]
    public function tasks(): array
    {
        return [new ScheduledTask('17 3 * * *', new PurgeExpiredSubmissions())];
    }
}
