<?php

declare(strict_types=1);

namespace Yiggle\Hive\Processing\Infrastructure\Messenger;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;
use Symfony\Component\Messenger\Event\WorkerStartedEvent;
use Symfony\Component\Messenger\Worker;
use Yiggle\Hive\Processing\Application\Queue\WorkerHeartbeatInterface;

/**
 * Records the heartbeat in the app cache on worker events, throttled to one write per interval.
 *
 * @internal
 */
final class WorkerHeartbeat implements WorkerHeartbeatInterface
{
    private const string CACHE_KEY = 'yiggle_hive.worker_heartbeat';

    private const int WRITE_INTERVAL_SECONDS = 30;

    private ?int $lastWrite = null;

    public function __construct(
        #[Autowire(service: 'cache.app')]
        private readonly CacheItemPoolInterface $cache,
        #[Autowire(param: 'yiggle_hive.processing.queue_transport')]
        private readonly string $queueTransport,
        private readonly ClockInterface $clock = new NativeClock(),
    ) {
    }

    #[AsEventListener]
    public function onWorkerStarted(WorkerStartedEvent $event): void
    {
        $this->beat($event->getWorker());
    }

    #[AsEventListener]
    public function onWorkerRunning(WorkerRunningEvent $event): void
    {
        $this->beat($event->getWorker());
    }

    #[\Override]
    public function lastSeen(): ?\DateTimeImmutable
    {
        $value = $this->cache->getItem(self::CACHE_KEY)->get();

        return \is_int($value) ? new \DateTimeImmutable('@' . $value) : null;
    }

    private function beat(Worker $worker): void
    {
        if (! \in_array($this->queueTransport, $worker->getMetadata()->getTransportNames(), true)) {
            return;
        }

        $now = $this->clock->now()->getTimestamp();
        // The running event fires on every loop; one cache write per interval is enough.
        if ($this->lastWrite !== null && $now - $this->lastWrite < self::WRITE_INTERVAL_SECONDS) {
            return;
        }

        $item = $this->cache->getItem(self::CACHE_KEY);
        $item->set($now);
        $this->cache->save($item);
        $this->lastWrite = $now;
    }
}
