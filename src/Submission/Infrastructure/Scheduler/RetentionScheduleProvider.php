<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Scheduler;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Yiggle\Hive\Submission\Application\Message\PurgeExpiredSubmissions;

/**
 * Registered only with symfony/scheduler installed; runs once `messenger:consume scheduler_yiggle_hive` does.
 *
 * @internal
 */
#[AsSchedule('yiggle_hive')]
final readonly class RetentionScheduleProvider implements ScheduleProviderInterface
{
    public function __construct(
        #[Autowire(service: 'cache.app')]
        private CacheInterface $state,
        #[Autowire(service: 'lock.factory')]
        private LockFactory $locks,
    ) {
    }

    #[\Override]
    public function getSchedule(): Schedule
    {
        // Without stored state a worker only sees runs after its own start, so a cron-started
        // worker (`--time-limit=55`) would miss 03:17 every night; the state lets it catch up once.
        return new Schedule()
            ->add(RecurringMessage::cron('17 3 * * *', new PurgeExpiredSubmissions()))
            ->stateful($this->state)
            ->processOnlyLastMissedRun(true)
            ->lock($this->locks->createLock('yiggle_hive.retention_schedule'));
    }
}
