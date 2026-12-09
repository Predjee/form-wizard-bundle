<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Domain\Model;

use Yiggle\Hive\Form\Domain\Model\FieldConfig;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;

/**
 * The places a form's structure sets: the places per choice option, and the items its option sources name. It counts
 * which of those places a set of answers takes, per step, field and option value; how many are taken already is not
 * its concern.
 *
 * @internal
 *
 * @phpstan-type OptionCounts array<string, array<string, array<string, int>>>
 */
final readonly class FormCapacities
{
    /**
     * @param OptionCounts $options places per option value, for choice fields with a capacity on at least one option
     */
    private function __construct(
        private WizardFormInterface $form,
        private array $options,
    ) {
    }

    public static function of(WizardFormInterface $form): self
    {
        $options = [];
        foreach ($form->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $config = $stepField->getField()->getConfig();
                foreach (\is_array($config['options'] ?? null) ? $config['options'] : [] as $option) {
                    if (\is_array($option) && \is_scalar($option['value'] ?? null) && is_numeric($option['capacity'] ?? null) && (int) $option['capacity'] >= 0) {
                        $options[$step->getUuid()][$stepField->getField()->getName()][(string) $option['value']] = (int) $option['capacity'];
                    }
                }
            }
        }

        return new self($form, $options);
    }

    public function hasOptionPlaces(): bool
    {
        return $this->options !== [];
    }

    public function hasSourcedItems(): bool
    {
        foreach ($this->form->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                if ($field->getOptionSource() !== null && array_any(FieldConfig::of($field->getConfig())->options(), static fn (array $option): bool => $option['itemReference'] !== null)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function placesOf(string $stepUuid, string $field, string $value): int
    {
        return $this->options[$stepUuid][$field][$value] ?? 0;
    }

    /**
     * How many places of each option the given submissions take, one per chosen option.
     *
     * @param iterable<array<string, mixed>> $submissions answers per step
     *
     * @return OptionCounts
     */
    public function count(iterable $submissions): array
    {
        $counts = [];
        foreach ($submissions as $answers) {
            foreach ($this->options as $stepUuid => $fields) {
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

    /**
     * Every option with places, with the item reference it is reserved under.
     *
     * @return \Generator<int, array{string, string, string, ItemReference}> step uuid, field name, option value, item
     */
    public function optionItems(): \Generator
    {
        foreach ($this->options as $stepUuid => $fields) {
            foreach ($fields as $name => $options) {
                foreach (array_keys($options) as $value) {
                    yield [(string) $stepUuid, (string) $name, (string) $value, ItemReference::option($this->form->getUuid(), (string) $stepUuid, (string) $name, (string) $value)];
                }
            }
        }
    }

    /**
     * The items the answers choose from the form's option sources, one place each.
     *
     * @param array<string, mixed> $answers answers per step
     *
     * @return list<ItemReference>
     */
    public function sourcedItems(array $answers): array
    {
        $items = [];
        foreach ($this->form->getSteps() as $step) {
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
}
