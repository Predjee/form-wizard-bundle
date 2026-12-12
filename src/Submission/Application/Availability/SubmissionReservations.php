<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Availability;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\Capacity\CapacityExceeded;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;
use Yiggle\Hive\Submission\Domain\Model\ItemReference;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Repository\ReservationRepositoryInterface;

/**
 * The places a submission holds, through the availability of each item: held when it is placed or its payment
 * starts, confirmed when it is paid or free, released when the payment fails or the order is refunded.
 *
 * @internal
 */
final readonly class SubmissionReservations
{
    /**
     * @param iterable<AvailabilityInterface> $availabilities
     * @param iterable<SubmissionItemsInterface> $submissionItems
     */
    public function __construct(
        private CapacityService $capacity,
        private ReservationRepositoryInterface $reservations,
        #[AutowireIterator(AvailabilityInterface::TAG)]
        private iterable $availabilities = [],
        private ClockInterface $clock = new NativeClock(),
        #[AutowireIterator(SubmissionItemsInterface::TAG)]
        private iterable $submissionItems = [],
    ) {
    }

    /**
     * Holds the places of a submission that was just stored; one that needs no payment keeps them at once. Runs
     * inside {@see CapacityService::guard()}, so the places are counted under the form's lock.
     *
     * @param array<string, mixed> $answers
     * @throws CapacityExceeded
     */
    public function place(FormInterface $form, SubmissionInterface $submission, array $answers): void
    {
        $this->hold($form, $submission, $answers);
        if ($submission->getStatus() === SubmissionStatus::Completed) {
            $this->confirm($submission);
        }
    }

    /**
     * Holds the places again for a new payment attempt, for the reservation period.
     *
     * @param array<string, mixed> $answers
     * @throws CapacityExceeded
     */
    public function hold(FormInterface $form, SubmissionInterface $submission, array $answers): void
    {
        $until = \DateTimeImmutable::createFromInterface($this->clock->now())
            ->modify(\sprintf('+%d minutes', $this->capacity->reservationMinutes()));
        foreach ($this->quantities($form, $submission, $answers) as $reference => $quantity) {
            $item = new ItemReference((string) $reference);
            try {
                $this->availabilityOf($item)?->reserve($item, $quantity, $submission->getUuid(), $until);
            } catch (ItemUnavailable) {
                throw new CapacityExceeded($item->equals(ItemReference::form($form->getUuid())) ? CapacityService::FULL : CapacityService::OPTION_FULL);
            }
        }
    }

    public function confirm(SubmissionInterface $submission): void
    {
        foreach ($this->availabilities as $availability) {
            $availability->confirm($submission->getUuid());
        }
    }

    public function release(SubmissionInterface $submission): void
    {
        foreach ($this->availabilities as $availability) {
            $availability->release($submission->getUuid());
        }
    }

    /**
     * How many places the submission holds and can give back: the largest quantity of one of its items, so a
     * registration that takes a place on the form and on an option counts once.
     */
    public function heldPlaces(SubmissionInterface $submission): int
    {
        $now = \DateTimeImmutable::createFromInterface($this->clock->now());
        $places = 0;
        foreach ($this->reservations->forSubmission($submission->getUuid()) as $reservation) {
            if ($reservation->isActiveAt($now)) {
                $places = max($places, $reservation->getQuantity());
            }
        }

        return $places;
    }

    /**
     * How many places the submission takes beyond a limit, because its payment completed after its hold lapsed and
     * the places were taken by then.
     */
    public function placesOverLimit(SubmissionInterface $submission): int
    {
        return $this->reservations->overLimitBySubmission([$submission->getUuid()])[$submission->getUuid()] ?? 0;
    }

    /**
     * Units per item the submission takes: one per place its answers take, plus its other items.
     *
     * @param array<string, mixed> $answers
     * @return array<string, int>
     */
    private function quantities(FormInterface $form, SubmissionInterface $submission, array $answers): array
    {
        $quantities = [];
        foreach ($this->capacity->items($form, $answers) as $item) {
            $quantities[$item->value] = ($quantities[$item->value] ?? 0) + 1;
        }
        foreach ($this->submissionItems as $items) {
            foreach ($items->items($submission) as $reference => $quantity) {
                $quantities[$reference] = ($quantities[$reference] ?? 0) + $quantity;
            }
        }

        return $quantities;
    }

    private function availabilityOf(ItemReference $item): ?AvailabilityInterface
    {
        foreach ($this->availabilities as $availability) {
            if ($availability->supports($item)) {
                return $availability;
            }
        }

        return null;
    }
}
