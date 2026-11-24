<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Service;

use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Application\Contract\CapacityCounterInterface;
use Yiggle\FormWizardBundle\Application\Exception\CapacityExceeded;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;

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
        private ?ClockInterface $clock = null,
    ) {
    }

    public function hasLimits(WizardFormInterface $form): bool
    {
        return $form->getAvailabilitySettings()->getOpenUntil() !== null || $form->getAvailabilitySettings()->getMaxRegistrations() !== null || $this->optionCapacities($form) !== [];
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
                        throw new CapacityExceeded(self::OPTION_FULL);
                    }
                }
            }
        }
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
        return \DateTimeImmutable::createFromInterface($this->clock?->now() ?? new \DateTimeImmutable());
    }
}
