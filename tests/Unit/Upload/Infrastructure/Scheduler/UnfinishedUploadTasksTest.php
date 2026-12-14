<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Upload\Infrastructure\Scheduler;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Scheduler\Generator\MessageGenerator;
use Yiggle\Hive\Shared\Infrastructure\Scheduler\YiggleHiveScheduleProvider;
use Yiggle\Hive\Upload\Application\Message\PurgeUnfinishedUploads;
use Yiggle\Hive\Upload\Infrastructure\Scheduler\UnfinishedUploadTasks;

final class UnfinishedUploadTasksTest extends TestCase
{
    public function testTheUploadPurgeRunsEveryHour(): void
    {
        $provider = new YiggleHiveScheduleProvider(new ArrayAdapter(), new LockFactory(new InMemoryStore()), [new UnfinishedUploadTasks()]);
        $clock = new MockClock('2026-12-14 10:00:00');
        $worker = new MessageGenerator($provider, 'yiggle_hive', $clock);

        self::assertSame([], iterator_to_array($worker->getMessages(), false));

        $clock->modify('10:20:00');
        $messages = iterator_to_array($worker->getMessages(), false);
        self::assertCount(1, $messages);
        self::assertInstanceOf(PurgeUnfinishedUploads::class, $messages[0]);

        $clock->modify('10:50:00');
        self::assertSame([], iterator_to_array($worker->getMessages(), false));

        $clock->modify('11:20:00');
        self::assertCount(1, iterator_to_array($worker->getMessages(), false));
    }
}
