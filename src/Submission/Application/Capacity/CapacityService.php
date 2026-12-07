<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Capacity;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Form\Domain\Model\FieldConfig;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\ItemReference;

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
        #[Autowire(param: 'yiggle_form_wizard.capacity.reservation_minutes')]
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
        return $form->getAvailabilitySettings()->getMaxRegistrations() !== null || $this->optionCapacities($form) !== [] || $this->hasSourcedItems($form);
    }

    /**
     * Why the form cannot be filled in right now, or null when it can.
     */
    public function unavailability(WizardFormInterface $form, ?string $excludeSubmission = null): ?string
    {
        $openUntil = $form->getAvailabilitySettings()->getOpenUntil();
        if ($openUntil !== null && $openUntil < $this->now()) {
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
        $capacities = $this->optionCapacities($form);
        if ($capacities === []) {
            return [];
        }

        $taken = $this->countOptions($capacities, $this->counter->takenAnswers($form->getUuid(), $this->reservedSince(), $excludeSubmission));
        $full = [];
        foreach ($capacities as $stepUuid => $fields) {
            foreach ($fields as $name => $options) {
                foreach ($options as $value => $capacity) {
                    if (($taken[$stepUuid][$name][$value] ?? 0) >= $capacity) {
                        $full[$stepUuid][$name][] = (string) $value;
                    }
                }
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

        $capacities = $this->optionCapacities($form);
        if ($capacities === []) {
            return;
        }

        $taken = $this->countOptions($capacities, $this->counter->takenAnswers($form->getUuid(), $this->reservedSince(), $excludeSubmission));
        $mine = $this->countOptions($capacities, [$answers]);
        foreach ($mine as $stepUuid => $fields) {
            foreach ($fields as $name => $values) {
                foreach ($values as $value => $count) {
                    if (($taken[$stepUuid][$name][$value] ?? 0) + $count > $capacities[$stepUuid][$name][$value]) {
                        throw new CapacityExceeded(self::OPTION_FULL, (string) $stepUuid);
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

        $capacities = $this->optionCapacities($form);
        foreach ($this->countOptions($capacities, [$answers]) as $stepUuid => $fields) {
            foreach ($fields as $name => $values) {
                foreach (array_keys($values) as $value) {
                    $items[] = ItemReference::option($form->getUuid(), (string) $stepUuid, (string) $name, (string) $value);
                }
            }
        }

        return [...$items, ...$this->sourcedItems($form, $answers)];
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

        $capacities = $this->optionCapacities($form);
        foreach ($this->optionReferences($form, $capacities) as [$stepUuid, $name, $value, $reference]) {
            if ($reference->equals($item)) {
                $taken = $this->countOptions($capacities, $this->counter->takenAnswers($form->getUuid(), $this->reservedSince(), $excludeSubmission));

                return max(0, $capacities[$stepUuid][$name][$value] - ($taken[$stepUuid][$name][$value] ?? 0));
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
        $capacities = $this->optionCapacities($form);
        if ($capacities === []) {
            return [];
        }

        $taken = $this->countOptions($capacities, $this->counter->takenAnswers($form->getUuid(), $this->reservedSince()));
        $places = [];
        foreach ($this->optionReferences($form, $capacities) as [$stepUuid, $name, $value, $reference]) {
            $places[$reference->value] = [
                'item' => $reference,
                'capacity' => $capacities[$stepUuid][$name][$value],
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
     * Places per option value, for choice fields with a capacity on at least one option.
     *
     * @return array<string, array<string, array<string, int>>>
     */
    private function optionCapacities(WizardFormInterface $form): array
    {
        $capacities = [];
        foreach ($form->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $config = $stepField->getField()->getConfig();
                foreach (\is_array($config['options'] ?? null) ? $config['options'] : [] as $option) {
                    if (\is_array($option) && \is_scalar($option['value'] ?? null) && is_numeric($option['capacity'] ?? null) && (int) $option['capacity'] >= 0) {
                        $capacities[$step->getUuid()][$stepField->getField()->getName()][(string) $option['value']] = (int) $option['capacity'];
                    }
                }
            }
        }

        return $capacities;
    }

    private function hasSourcedItems(WizardFormInterface $form): bool
    {
        foreach ($form->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                if ($field->getOptionSource() !== null && array_any(FieldConfig::of($field->getConfig())->options(), static fn (array $option): bool => $option['itemReference'] !== null)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $answers
     * @return list<ItemReference>
     */
    private function sourcedItems(WizardFormInterface $form, array $answers): array
    {
        $items = [];
        foreach ($form->getSteps() as $step) {
            $stepAnswers = $answers[$step->getUuid()] ?? null;
            if (! \is_array($stepAnswers)) {
                continue;
            }
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                if ($field->getOptionSource() === null) {
                    continue;
                }
                $chosen = $stepAnswers[$field->getName()] ?? null;
                $chosen = array_map(strval(...), array_filter(\is_array($chosen) ? $chosen : [$chosen], \is_scalar(...)));
                foreach (FieldConfig::of($field->getConfig())->options() as $option) {
                    if ($option['itemReference'] !== null && \in_array($option['value'], $chosen, true)) {
                        $items[] = new ItemReference($option['itemReference']);
                    }
                }
            }
        }

        return $items;
    }

    /**
     * @param array<string, array<string, array<string, int>>> $capacities
     * @return \Generator<int, array{string, string, string, ItemReference}>
     */
    private function optionReferences(WizardFormInterface $form, array $capacities): \Generator
    {
        foreach ($capacities as $stepUuid => $fields) {
            foreach ($fields as $name => $options) {
                foreach (array_keys($options) as $value) {
                    yield [(string) $stepUuid, (string) $name, (string) $value, ItemReference::option($form->getUuid(), (string) $stepUuid, (string) $name, (string) $value)];
                }
            }
        }
    }

    /**
     * @param array<string, array<string, array<string, int>>> $capacities
     * @param iterable<array<string, mixed>> $submissions
     * @return array<string, array<string, array<string, int>>>
     */
    private function countOptions(array $capacities, iterable $submissions): array
    {
        $counts = [];
        foreach ($submissions as $answers) {
            foreach ($capacities as $stepUuid => $fields) {
                $stepAnswers = $answers[$stepUuid] ?? null;
                if (! \is_array($stepAnswers)) {
                    continue;
                }
                foreach (array_keys($fields) as $name) {
                    $chosen = $stepAnswers[$name] ?? null;
                    foreach (\is_array($chosen) ? $chosen : [$chosen] as $value) {
                        if (\is_scalar($value) && isset($fields[$name][(string) $value])) {
                            $counts[$stepUuid][$name][(string) $value] = ($counts[$stepUuid][$name][(string) $value] ?? 0) + 1;
                        }
                    }
                }
            }
        }

        return $counts;
    }

    private function reservedSince(): \DateTimeImmutable
    {
        return $this->now()->modify(\sprintf('-%d minutes', $this->reservationMinutes));
    }

    private function now(): \DateTimeImmutable
    {
        return $this->clock->now();
    }
}
