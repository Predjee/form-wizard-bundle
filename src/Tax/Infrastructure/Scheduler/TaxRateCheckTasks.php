<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Infrastructure\Scheduler;

use Yiggle\Hive\Shared\Application\Schedule\ScheduledTask;
use Yiggle\Hive\Shared\Application\Schedule\ScheduledTasksInterface;
use Yiggle\Hive\Tax\Application\Message\CheckOfficialTaxRates;

/**
 * @internal
 */
final readonly class TaxRateCheckTasks implements ScheduledTasksInterface
{
    #[\Override]
    public function tasks(): array
    {
        return [new ScheduledTask('41 4 * * 1', new CheckOfficialTaxRates())];
    }
}
