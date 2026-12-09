<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Infrastructure\Scheduler;

use Yiggle\Hive\Commerce\Application\Message\CheckOfficialTaxRates;
use Yiggle\Hive\Shared\Application\Schedule\ScheduledTask;
use Yiggle\Hive\Shared\Application\Schedule\ScheduledTasksInterface;

/**
 * Registered only while `yiggle_hive.commerce.tax_rate_check.enabled` is true.
 *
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
