<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Port;

/**
 * Reads which notifications were sent, for the admin.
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
