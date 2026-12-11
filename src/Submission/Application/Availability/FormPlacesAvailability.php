<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Availability;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;
use Yiggle\Hive\Submission\Domain\Model\ItemReference;
use Yiggle\Hive\Submission\Domain\Model\Reservation;
use Yiggle\Hive\Submission\Domain\Model\ReservationState;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Repository\ReservationRepositoryInterface;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;

/**
 * Places of a form with a maximum and of options with places. The places left are counted over the submissions by
 * {@see CapacityService}, as before reservations existed; a released reservation takes its submission out of that
 * count. Reserving runs under the form's lock that {@see CapacityService::guard()} takes.
 *
 * @internal
 */
final readonly class FormPlacesAvailability implements AvailabilityInterface
{
    public function __construct(
        private CapacityService $capacity,
        private FormRepositoryInterface $forms,
        private SubmissionRepositoryInterface $submissions,
        private ReservationRepositoryInterface $reservations,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    #[\Override]
    public function supports(ItemReference $item): bool
    {
        return $item->formUuid() !== null;
    }

    #[\Override]
    public function left(ItemReference $item): ?int
    {
        $form = $this->form($item);

        return $form === null ? null : $this->capacity->left($form, $item);
    }

    #[\Override]
    public function reserve(ItemReference $item, int $quantity, string $submissionUuid, \DateTimeImmutable $until): void
    {
        $submission = $this->submissions->findByUuid($submissionUuid) ?? throw new \InvalidArgumentException(\sprintf('Submission "%s" is not stored.', $submissionUuid));
        $form = $submission->getForm();
        if ($item->formUuid() !== $form->getUuid()) {
            throw new \InvalidArgumentException(\sprintf('Item "%s" is not part of the submission\'s form.', $item->value));
        }

        $left = $this->capacity->left($form, $item, $submissionUuid);
        if ($left !== null && $left < $quantity) {
            throw new ItemUnavailable($item, $quantity, $left);
        }

        $now = $this->now();
        $reservation = $this->reservations->find($submissionUuid, $item);
        if ($reservation === null) {
            $reservation = new Reservation(Submission::of($submission), $item, $quantity, $until, $now);
        } else {
            $reservation->hold($quantity, $until, $now);
        }
        $this->reservations->save($reservation);
    }

    #[\Override]
    public function confirm(string $submissionUuid): void
    {
        $reservations = $this->own($submissionUuid);
        foreach ($reservations as $reservation) {
            $reservation->confirm($this->placesLeftFor($reservation, $submissionUuid));
        }
        $this->reservations->save(...$reservations);
    }

    #[\Override]
    public function release(string $submissionUuid): void
    {
        $reservations = $this->own($submissionUuid);
        foreach ($reservations as $reservation) {
            $reservation->release($this->now());
        }
        $this->reservations->save(...$reservations);
    }

    /**
     * Places the others leave for a reservation being confirmed; only one whose hold lapsed can find fewer.
     */
    private function placesLeftFor(Reservation $reservation, string $submissionUuid): ?int
    {
        if ($reservation->getState() === ReservationState::Confirmed || $reservation->isWaitingAt($this->now())) {
            return null;
        }

        return $this->capacity->left($reservation->getSubmission()->getForm(), $reservation->getItem(), $submissionUuid);
    }

    /**
     * @return list<Reservation>
     */
    private function own(string $submissionUuid): array
    {
        return array_values(array_filter(
            $this->reservations->forSubmission($submissionUuid, 'form:'),
            fn (Reservation $reservation): bool => $this->supports($reservation->getItem()),
        ));
    }

    private function form(ItemReference $item): ?FormInterface
    {
        $uuid = $item->formUuid();

        return $uuid === null ? null : $this->forms->findByUuid($uuid);
    }

    private function now(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->clock->now());
    }
}
