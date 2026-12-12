<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Infrastructure\Scheduler;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Yiggle\Hive\Shared\Application\Schedule\ScheduledTasksInterface;

/**
 * Registered only with symfony/scheduler installed; runs once `messenger:consume scheduler_yiggle_hive` does.
 *
 * @internal
 */
#[AsSchedule('yiggle_hive')]
final readonly class YiggleHiveScheduleProvider implements ScheduleProviderInterface
{
    /**
     * @param iterable<ScheduledTasksInterface> $tasks
     */
    public function __construct(
        #[Autowire(service: 'cache.app')]
        private CacheInterface $state,
        #[Autowire(service: 'lock.factory')]
        private LockFactory $locks,
        #[AutowireIterator(ScheduledTasksInterface::TAG)]
        private iterable $tasks = [],
    ) {
    }

    #[\Override]
    public function getSchedule(): Schedule
    {
        $schedule = new Schedule();
        foreach ($this->tasks as $provider) {
            foreach ($provider->tasks() as $task) {
                $schedule->add(RecurringMessage::cron($task->cron, $task->message));
            }
        }

        // Without stored state a worker only sees runs after its own start, so a cron-started
        // worker (`--time-limit=55`) would miss a nightly run; the state lets it catch up once.
        return $schedule
            ->stateful($this->state)
            ->processOnlyLastMissedRun(true)
            ->lock($this->locks->createLock('yiggle_hive.schedule'));
    }
}
