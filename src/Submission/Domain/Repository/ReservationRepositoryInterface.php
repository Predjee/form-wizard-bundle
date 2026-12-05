<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Domain\Repository;

use Yiggle\FormWizardBundle\Submission\Domain\Model\ItemReference;
use Yiggle\FormWizardBundle\Submission\Domain\Model\Reservation;

/**
 * @internal
 */
interface ReservationRepositoryInterface
{
    public function find(string $submissionUuid, ItemReference $item): ?Reservation;

    /**
     * Reservations of the submission whose item reference starts with the prefix.
     *
     * @return list<Reservation>
     */
    public function forSubmission(string $submissionUuid, string $itemPrefix = ''): array;

    /**
     * Stores the reservation and its changes.
     */
    public function save(Reservation ...$reservations): void;

    /**
     * Places held for payments that have not expired, per item reference that starts with the prefix.
     *
     * @return array<string, int>
     */
    public function waitingByItem(string $itemPrefix, \DateTimeImmutable $now): array;
}
