<?php

declare(strict_types=1);

namespace Yiggle\Hive\Processing\Application\Monitoring;

/**
 * @internal
 */
final readonly class ProcessingSnapshot
{
    public function __construct(
        public \DateTimeImmutable $now,
        public ?int $queued,
        public ?int $failed,
        public ?\DateTimeImmutable $workerSeenAt,
        public int $unconfirmed,
    ) {
    }
}
