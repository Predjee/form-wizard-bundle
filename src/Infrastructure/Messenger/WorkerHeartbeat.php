<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Messenger;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;
use Symfony\Component\Messenger\Event\WorkerStartedEvent;
use Symfony\Component\Messenger\Worker;

/**
 * Remembers when a consumer of the queue transport last ran, so the admin can tell a stopped cron job from an empty queue.
 *
 * @internal
 */
final class WorkerHeartbeat
{
    private const string CACHE_KEY = 'yiggle_form_wizard.worker_heartbeat';

    private const int WRITE_INTERVAL_SECONDS = 30;

    private ?int $lastWrite = null;

    public function __construct(
        #[Autowire(service: 'cache.app')]
        private readonly CacheItemPoolInterface $cache,
        #[Autowire(param: 'yiggle_form_wizard.processing.queue_transport')]
        private readonly string $queueTransport,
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

        $now = time();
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
