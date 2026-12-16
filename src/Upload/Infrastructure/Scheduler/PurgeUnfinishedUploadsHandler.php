<?php

declare(strict_types=1);

namespace Yiggle\Hive\Upload\Infrastructure\Scheduler;

use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\Hive\Upload\Application\Message\PurgeUnfinishedUploads;
use Yiggle\Hive\Upload\Application\Storage\FileStorageInterface;

/**
 * @internal
 */
#[AsMessageHandler]
final readonly class PurgeUnfinishedUploadsHandler
{
    public function __construct(
        private FileStorageInterface $storage,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(PurgeUnfinishedUploads $message): void
    {
        $before = $this->clock->now()->modify(sprintf('-%d hours', PurgeUnfinishedUploads::MAX_AGE_HOURS));
        $deleted = $this->storage->purgeTemporary($before);
        $this->logger->info('Yiggle Hive: unfinished uploads purged.', [
            'deleted' => $deleted,
        ]);
    }
}
