<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Shared\Infrastructure\Scheduler;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Scheduler\Generator\MessageGenerator;
use Yiggle\Hive\Shared\Infrastructure\Scheduler\YiggleHiveScheduleProvider;
use Yiggle\Hive\Submission\Application\Message\PurgeExpiredSubmissions;
use Yiggle\Hive\Submission\Infrastructure\Scheduler\RetentionTasks;

final class YiggleHiveScheduleProviderTest extends TestCase
{
    public function testAWorkerStartedAfterThePurgeTimeStillRunsTheMissedPurge(): void
    {
        $provider = new YiggleHiveScheduleProvider(new ArrayAdapter(), new LockFactory(new InMemoryStore()), [new RetentionTasks()]);

        $this->assertSame([], $this->messagesAt($provider, '2026-12-08 03:16:55'));

        $messages = $this->messagesAt($provider, '2026-12-08 03:17:01');

        $this->assertCount(1, $messages);
        $this->assertInstanceOf(PurgeExpiredSubmissions::class, $messages[0]);
    }

    public function testAWorkerDownForDaysRunsThePurgeOnlyOnce(): void
    {
        $provider = new YiggleHiveScheduleProvider(new ArrayAdapter(), new LockFactory(new InMemoryStore()), [new RetentionTasks()]);

        $this->messagesAt($provider, '2026-12-01 12:00:00');

        $this->assertCount(1, $this->messagesAt($provider, '2026-12-08 12:00:00'));
    }

    /**
     * @return list<object>
     */
    private function messagesAt(YiggleHiveScheduleProvider $provider, string $now): array
    {
        $worker = new MessageGenerator($provider, 'yiggle_hive', new MockClock($now));

        return array_values(iterator_to_array($worker->getMessages(), false));
    }
}
