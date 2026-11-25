<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Processing\Infrastructure\Messenger;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;
use Symfony\Component\Messenger\Event\WorkerStartedEvent;
use Symfony\Component\Messenger\Worker;
use Yiggle\FormWizardBundle\Processing\Infrastructure\Messenger\WorkerHeartbeat;
use Yiggle\FormWizardBundle\Tests\Support\Processing\FakeReceiver;
use Yiggle\FormWizardBundle\Tests\Support\Shared\RecordingBus;

final class WorkerHeartbeatTest extends TestCase
{
    public function testIsEmptyBeforeAConsumerRan(): void
    {
        self::assertNull(new WorkerHeartbeat(new ArrayAdapter(), 'async')->lastSeen());
    }

    public function testRecordsAConsumerOfTheQueueTransport(): void
    {
        $cache = new ArrayAdapter();
        $heartbeat = new WorkerHeartbeat($cache, 'async');

        $heartbeat->onWorkerStarted(new WorkerStartedEvent($this->worker('async')));

        $seen = new WorkerHeartbeat($cache, 'async')->lastSeen();
        self::assertNotNull($seen);
        self::assertEqualsWithDelta(time(), $seen->getTimestamp(), 2);
    }

    public function testIgnoresConsumersOfOtherTransports(): void
    {
        $heartbeat = new WorkerHeartbeat(new ArrayAdapter(), 'async');

        $heartbeat->onWorkerRunning(new WorkerRunningEvent($this->worker('failed'), true));

        self::assertNull($heartbeat->lastSeen());
    }

    private function worker(string $transport): Worker
    {
        return new Worker([
            $transport => new FakeReceiver([]),
        ], new RecordingBus());
    }
}
