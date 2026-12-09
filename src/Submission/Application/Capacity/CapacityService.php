<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Capacity;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Submission\Domain\Model\FormCapacities;
use Yiggle\Hive\Submission\Domain\Model\ItemReference;

/**
 * Registration limits: a closing moment, a maximum number of places and places per choice option.
 * Completed submissions hold a place; an open payment holds one for the reservation period.
 *
 * @internal
 */
final readonly class CapacityService
{
    public const string CLOSED = 'closed';

    public const string FULL = 'full';

    public const string OPTION_FULL = 'option_full';

    public function __construct(
        private CapacityCounterInterface $counter,
        #[Autowire(param: 'yiggle_hive.capacity.reservation_minutes')]
        private int $reservationMinutes = 30,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    public function hasLimits(WizardFormInterface $form): bool
    {
        return $form->getAvailabilitySettings()->getOpenUntil() !== null || $this->limitsPlaces($form);
    }

    public function limitsPlaces(WizardFormInterface $form): bool
    {
        $capacities = FormCapacities::of($form);

        return $form->getAvailabilitySettings()->getMaxRegistrations() !== null || $capacities->hasOptionPlaces() || $capacities->hasSourcedItems();
    }

    /**
     * Why the form cannot be filled in right now, or null when it can.
     */
    public function unavailability(WizardFormInterface $form, ?string $excludeSubmission = null): ?string
    {
        $openUntil = $form->getAvailabilitySettings()->getOpenUntil();
        if ($openUntil !== null && $openUntil < $this->clock->now()) {
            return self::CLOSED;
        }

        $max = $form->getAvailabilitySettings()->getMaxRegistrations();
        if ($max !== null && $this->counter->countTaken($form->getUuid(), $this->reservedSince(), $excludeSubmission) >= $max) {
            return self::FULL;
        }

        return null;
    }

    /**
     * @return array{taken: int, max: int|null}
     */
    public function places(WizardFormInterface $form): array
    {
        return [
            'taken' => $this->counter->countTaken($form->getUuid(), $this->reservedSince()),
            'max' => $form->getAvailabilitySettings()->getMaxRegistrations(),
        ];
    }

    /**
     * Option values without places left, per step and field.
     *
     * @return array<string, array<string, list<string>>>
     */
    public function fullOptions(WizardFormInterface $form, ?string $excludeSubmission = null): array
    {
        $capacities = FormCapacities::of($form);
        if (! $capacities->hasOptionPlaces()) {
            return [];
        }

        $taken = $this->taken($form, $capacities, $excludeSubmission);
        $full = [];
        foreach ($capacities->optionItems() as [$stepUuid, $name, $value]) {
            if (($taken[$stepUuid][$name][$value] ?? 0) >= $capacities->placesOf($stepUuid, $name, $value)) {
                $full[$stepUuid][$name][] = $value;
            }
        }

        return $full;
    }

    /**
     * Checks a submission's answers against the places left, other submissions only.
     *
     * @param array<string, mixed> $answers
     * @throws CapacityExceeded
     */
    public function assertAvailable(WizardFormInterface $form, array $answers, ?string $excludeSubmission = null): void
    {
        $reason = $this->unavailability($form, $excludeSubmission);
        if ($reason !== null) {
            throw new CapacityExceeded($reason);
        }

        $capacities = FormCapacities::of($form);
        if (! $capacities->hasOptionPlaces()) {
            return;
        }

        $taken = $this->taken($form, $capacities, $excludeSubmission);
        foreach ($capacities->count([$answers]) as $stepUuid => $fields) {
            foreach ($fields as $name => $values) {
                foreach ($values as $value => $count) {
                    if (($taken[$stepUuid][$name][$value] ?? 0) + $count > $capacities->placesOf($stepUuid, $name, (string) $value)) {
                        throw new CapacityExceeded(self::OPTION_FULL, $stepUuid);
                    }
                }
            }
        }
    }

    /**
     * The items the answers take places of: the form when it has a maximum, every chosen option with places and
     * every chosen option from an option source that names an item. One place each.
     *
     * @param array<string, mixed> $answers
     * @return list<ItemReference>
     */
    public function items(WizardFormInterface $form, array $answers): array
    {
        $items = [];
        if ($form->getAvailabilitySettings()->getMaxRegistrations() !== null) {
            $items[] = ItemReference::form($form->getUuid());
        }

        $capacities = FormCapacities::of($form);
        foreach ($capacities->count([$answers]) as $stepUuid => $fields) {
            foreach ($fields as $name => $values) {
                foreach (array_keys($values) as $value) {
                    $items[] = ItemReference::option($form->getUuid(), $stepUuid, $name, (string) $value);
                }
            }
        }

        return [...$items, ...$capacities->sourcedItems($answers)];
    }

    /**
     * Places left of one of the form's own items, or null when it has no limit.
     */
    public function left(WizardFormInterface $form, ItemReference $item, ?string $excludeSubmission = null): ?int
    {
        if ($item->equals(ItemReference::form($form->getUuid()))) {
            $max = $form->getAvailabilitySettings()->getMaxRegistrations();

            return $max === null ? null : max(0, $max - $this->counter->countTaken($form->getUuid(), $this->reservedSince(), $excludeSubmission));
        }

        $capacities = FormCapacities::of($form);
        foreach ($capacities->optionItems() as [$stepUuid, $name, $value, $reference]) {
            if ($reference->equals($item)) {
                $taken = $this->taken($form, $capacities, $excludeSubmission);

                return max(0, $capacities->placesOf($stepUuid, $name, $value) - ($taken[$stepUuid][$name][$value] ?? 0));
            }
        }

        return null;
    }

    /**
     * Places taken per option with places, keyed by item reference: paid and free ones and those held for a payment.
     *
     * @return array<string, array{item: ItemReference, capacity: int, taken: int}>
     */
    public function optionPlaces(WizardFormInterface $form): array
    {
        $capacities = FormCapacities::of($form);
        if (! $capacities->hasOptionPlaces()) {
            return [];
        }

        $taken = $this->taken($form, $capacities);
        $places = [];
        foreach ($capacities->optionItems() as [$stepUuid, $name, $value, $reference]) {
            $places[$reference->value] = [
                'item' => $reference,
                'capacity' => $capacities->placesOf($stepUuid, $name, $value),
                'taken' => $taken[$stepUuid][$name][$value] ?? 0,
            ];
        }

        return $places;
    }

    public function reservationMinutes(): int
    {
        return $this->reservationMinutes;
    }

    /**
     * Runs the operation (saving a submission, starting its payment) only while places are left, and so that
     * two visitors can never both take the last one.
     *
     * @template T
     * @param array<string, mixed> $answers
     * @param callable(): T $operation
     * @return T
     * @throws CapacityExceeded
     */
    public function guard(WizardFormInterface $form, array $answers, callable $operation, ?string $excludeSubmission = null): mixed
    {
        if (! $this->hasLimits($form)) {
            return $operation();
        }

        return $this->counter->exclusively($form, function () use ($form, $answers, $operation, $excludeSubmission): mixed {
            $this->assertAvailable($form, $answers, $excludeSubmission);

            return $operation();
        });
    }

    /**
     * The option places other submissions take: completed ones and those held for a payment.
     *
     * @return array<string, array<string, array<string, int>>>
     */
    private function taken(WizardFormInterface $form, FormCapacities $capacities, ?string $excludeSubmission = null): array
    {
        return $capacities->count($this->counter->takenAnswers($form->getUuid(), $this->reservedSince(), $excludeSubmission));
    }

    private function reservedSince(): \DateTimeImmutable
    {
        return $this->clock->now()->modify(\sprintf('-%d minutes', $this->reservationMinutes));
    }
}
