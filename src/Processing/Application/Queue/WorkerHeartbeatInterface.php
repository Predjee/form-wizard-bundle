<?php

declare(strict_types=1);

namespace Yiggle\Hive\Processing\Application\Queue;

/**
 * So the admin can tell a stopped cron job from an empty queue.
 *
 * @internal
 */
interface WorkerHeartbeatInterface
{
    public function lastSeen(): ?\DateTimeImmutable;
}
