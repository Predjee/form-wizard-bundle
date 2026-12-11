<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;
use Yiggle\Hive\Submission\Domain\Model\FormCapacities;
use Yiggle\Hive\Submission\Domain\Model\ItemReference;
use Yiggle\Hive\Submission\Domain\Repository\ReservationRepositoryInterface;

/**
 * Places per option with places, for the option's setting in the form builder: "12 of 50 taken, 3 waiting for
 * payment". Taken counts paid and free submissions; waiting counts places held for an open payment.
 *
 * @internal
 *
 * @phpstan-type Usage array<string, array{taken: int, waiting: int}>
 */
final readonly class OptionPlaces
{
    public function __construct(
        private CapacityService $capacity,
        private ReservationRepositoryInterface $reservations,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    /**
     * Usage per step field uuid, and for the fields inside a repeatable group per group step field uuid and row
     * field name.
     *
     * @return array{fields: array<string, Usage>, rows: array<string, array<string, Usage>>}
     */
    public function of(FormInterface $form): array
    {
        $usage = [
            'fields' => [],
            'rows' => [],
        ];
        $places = $this->capacity->optionPlaces($form);
        if ($places === []) {
            return $usage;
        }
        $waiting = $this->reservations->waitingByItem(ItemReference::formPrefix($form->getUuid()), \DateTimeImmutable::createFromInterface($this->clock->now()));

        foreach ($form->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                $config = $field->getConfig();
                $options = $this->usage($places, $waiting, $form->getUuid(), $step->getUuid(), $field->getName(), $config);
                if ($options !== []) {
                    $usage['fields'][$stepField->getUuid()] = $options;
                }
                foreach (\is_array($config['rowFields'] ?? null) ? $config['rowFields'] : [] as $rowField) {
                    if (! \is_array($rowField) || ! \is_string($rowField['name'] ?? null)) {
                        continue;
                    }
                    $options = $this->usage($places, $waiting, $form->getUuid(), $step->getUuid(), FormCapacities::rowField($field->getName(), $rowField['name']), $rowField);
                    if ($options !== []) {
                        $usage['rows'][$stepField->getUuid()][$rowField['name']] = $options;
                    }
                }
            }
        }

        return $usage;
    }

    /**
     * @param array<string, array{item: ItemReference, capacity: int, taken: int}> $places
     * @param array<string, int> $waiting
     * @param array<mixed> $config
     *
     * @return Usage
     */
    private function usage(array $places, array $waiting, string $formUuid, string $stepUuid, string $fieldKey, array $config): array
    {
        $usage = [];
        foreach (\is_array($config['options'] ?? null) ? $config['options'] : [] as $option) {
            if (! \is_array($option) || ! \is_scalar($option['value'] ?? null)) {
                continue;
            }
            $value = (string) $option['value'];
            $reference = ItemReference::option($formUuid, $stepUuid, $fieldKey, $value)->value;
            if (! isset($places[$reference])) {
                continue;
            }
            $held = min($waiting[$reference] ?? 0, $places[$reference]['taken']);
            $usage[$value] = [
                'taken' => $places[$reference]['taken'] - $held,
                'waiting' => $held,
            ];
        }

        return $usage;
    }
}
