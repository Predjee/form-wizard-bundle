<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Upload\Infrastructure\Scheduler;

use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Yiggle\Hive\Upload\Application\Message\PurgeUnfinishedUploads;
use Yiggle\Hive\Upload\Domain\Model\FileReference;
use Yiggle\Hive\Upload\Infrastructure\Flysystem\FlysystemFileStorage;
use Yiggle\Hive\Upload\Infrastructure\Scheduler\PurgeUnfinishedUploadsHandler;

final class PurgeUnfinishedUploadsHandlerTest extends TestCase
{
    public function testOnlyTemporaryUploadsOlderThanTheLimitArePurged(): void
    {
        $root = sys_get_temp_dir() . '/hive_bundle/purge_' . bin2hex(random_bytes(4));
        $storage = new FlysystemFileStorage(new Filesystem(new LocalFilesystemAdapter($root)));
        $now = time();
        $old = $this->store($storage, $root . '/tmp', $now - 25 * 3600);
        $recent = $this->store($storage, $root . '/tmp', $now - 23 * 3600);
        $submitted = $this->store($storage, $root . '/tmp', $now - 72 * 3600);
        self::assertTrue($storage->moveToSubmission($submitted->id, 'sub-1'));

        $handler = new PurgeUnfinishedUploadsHandler($storage, new MockClock(new \DateTimeImmutable('@' . $now)), new NullLogger());
        $handler(new PurgeUnfinishedUploads());

        self::assertFalse($storage->hasTemporary($old->id));
        self::assertTrue($storage->hasTemporary($recent->id));
        self::assertNotNull($storage->readStream('sub-1', $submitted->id));
    }

    private function store(FlysystemFileStorage $storage, string $temporaryDirectory, int $modifiedAt): FileReference
    {
        $file = FileReference::create('a.txt', 1, 'text/plain');
        $source = tempnam(sys_get_temp_dir(), 'fw');
        self::assertIsString($source);
        file_put_contents($source, 'x');
        $storage->storeTemporary($file->id, $source);
        touch($temporaryDirectory . '/' . $file->id, $modifiedAt);

        return $file;
    }
}
