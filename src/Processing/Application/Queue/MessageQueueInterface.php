<?php

declare(strict_types=1);

namespace Yiggle\Hive\Processing\Application\Queue;

/**
 * A figure that cannot be read is null, not an error: the dashboard must keep working when a transport is down.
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

    public function retry(string $id): bool;

    public function remove(string $id): bool;
}
