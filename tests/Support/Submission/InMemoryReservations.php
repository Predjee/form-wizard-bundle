<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Submission;

use Yiggle\FormWizardBundle\Submission\Domain\Model\ItemReference;
use Yiggle\FormWizardBundle\Submission\Domain\Model\Reservation;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\ReservationRepositoryInterface;

final class InMemoryReservations implements ReservationRepositoryInterface
{
    /**
     * @var list<Reservation>
     */
    public array $reservations = [];

    #[\Override]
    public function find(string $submissionUuid, ItemReference $item): ?Reservation
    {
        foreach ($this->reservations as $reservation) {
            if ($reservation->getSubmission()->getUuid() === $submissionUuid && $reservation->getItem()->equals($item)) {
                return $reservation;
            }
        }

        return null;
    }

    #[\Override]
    public function forSubmission(string $submissionUuid, string $itemPrefix = ''): array
    {
        return array_values(array_filter(
            $this->reservations,
            static fn (Reservation $reservation): bool => $reservation->getSubmission()->getUuid() === $submissionUuid
                && str_starts_with($reservation->getItem()->value, $itemPrefix),
        ));
    }

    #[\Override]
    public function save(Reservation ...$reservations): void
    {
        foreach ($reservations as $reservation) {
            if (! \in_array($reservation, $this->reservations, true)) {
                $this->reservations[] = $reservation;
            }
        }
    }

    #[\Override]
    public function waitingByItem(string $itemPrefix, \DateTimeImmutable $now): array
    {
        $waiting = [];
        foreach ($this->reservations as $reservation) {
            $item = $reservation->getItem()->value;
            if (str_starts_with($item, $itemPrefix) && $reservation->isWaitingAt($now)) {
                $waiting[$item] = ($waiting[$item] ?? 0) + $reservation->getQuantity();
            }
        }

        return $waiting;
    }
}
