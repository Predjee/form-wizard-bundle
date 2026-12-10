<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Port;

/**
 * Reads which notifications were sent, for the admin. A claim still being sent does not count as sent.
 *
 * @internal
 */
interface SentMailQueryInterface
{
    /**
     * @return array<string, \DateTimeImmutable> when each notification type was sent for one submission
     */
    public function sentFor(string $submissionUuid): array;

    /**
     * @param list<string> $submissionUuids
     * @return array<string, \DateTimeImmutable> when the notification type was sent, per submission uuid
     */
    public function sentAt(array $submissionUuids, string $type): array;
}
