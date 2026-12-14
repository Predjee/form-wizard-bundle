<?php

declare(strict_types=1);

namespace Yiggle\Hive\Upload\Infrastructure\Scheduler;

use Yiggle\Hive\Shared\Application\Schedule\ScheduledTask;
use Yiggle\Hive\Shared\Application\Schedule\ScheduledTasksInterface;
use Yiggle\Hive\Upload\Application\Message\PurgeUnfinishedUploads;

/**
 * @internal
 */
final readonly class UnfinishedUploadTasks implements ScheduledTasksInterface
{
    #[\Override]
    public function tasks(): array
    {
        return [new ScheduledTask('17 * * * *', new PurgeUnfinishedUploads())];
    }
}
