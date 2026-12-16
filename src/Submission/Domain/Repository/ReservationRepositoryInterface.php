<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Domain\Repository;

use Yiggle\Hive\Submission\Domain\Model\ItemReference;
use Yiggle\Hive\Submission\Domain\Model\Reservation;

/**
 * @internal
 */
interface ReservationRepositoryInterface
{
    public function find(string $submissionUuid, ItemReference $item): ?Reservation;

    /**
     * @return list<Reservation>
     */
    public function forSubmission(string $submissionUuid, string $itemPrefix = ''): array;

    public function save(Reservation ...$reservations): void;

    /**
     * Per item reference that starts with the prefix.
     *
     * @return array<string, int>
     */
    public function waitingByItem(string $itemPrefix, \DateTimeImmutable $now): array;

    /**
     * For the submissions that have any.
     *
     * @param list<string> $submissionUuids
     * @return array<string, int> keyed by submission uuid
     */
    public function overLimitBySubmission(array $submissionUuids): array;
}
