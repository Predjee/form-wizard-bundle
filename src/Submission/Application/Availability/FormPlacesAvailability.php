<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Availability;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityService;
use Yiggle\FormWizardBundle\Submission\Domain\Model\ItemReference;
use Yiggle\FormWizardBundle\Submission\Domain\Model\Reservation;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\ReservationRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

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
        private WizardFormRepositoryInterface $forms,
        private WizardSubmissionRepositoryInterface $submissions,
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
            $reservation = new Reservation($submission, $item, $quantity, $until, $now);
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
            $reservation->confirm();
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
     * @return list<Reservation>
     */
    private function own(string $submissionUuid): array
    {
        return array_values(array_filter(
            $this->reservations->forSubmission($submissionUuid, 'form:'),
            fn (Reservation $reservation): bool => $this->supports($reservation->getItem()),
        ));
    }

    private function form(ItemReference $item): ?WizardFormInterface
    {
        $uuid = $item->formUuid();

        return $uuid === null ? null : $this->forms->findByUuid($uuid);
    }

    private function now(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->clock->now());
    }
}
