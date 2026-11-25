<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Processing\Application\Queue;

/**
 * The queue and failure transports of the background processing. A figure that cannot be read is null rather than an
 * error, because the dashboard must keep working when a transport is down.
 *
 * @internal
 */
interface MessageQueueInterface
{
    public function queuedCount(): ?int;

    public function failedCount(): ?int;

    /**
     * @return list<FailedMessage>|null null when the failure transport cannot be listed
     */
    public function failedMessages(int $limit): ?array;

    /**
     * Queues the failed message again; false when it no longer exists.
     */
    public function retry(string $id): bool;

    /**
     * Removes the failed message; false when it no longer exists.
     */
    public function remove(string $id): bool;
}
