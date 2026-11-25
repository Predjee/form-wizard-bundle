<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Processing\Application\Queue;

/**
 * When a consumer of the queue transport last ran, so the admin can tell a stopped cron job from an empty queue.
 *
 * @internal
 */
interface WorkerHeartbeatInterface
{
    public function lastSeen(): ?\DateTimeImmutable;
}
