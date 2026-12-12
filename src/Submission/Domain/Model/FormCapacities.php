<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Domain\Model;

use Yiggle\Hive\Form\Domain\Model\FieldConfig;
use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * The places a form's structure sets: what one place is, the places per choice option, and the items its option
 * sources name. A place is one registration, or one row of the repeatable group the form names; an option with
 * places inside such a group takes one place per row that chooses it. It counts which places a set of answers
 * takes, per step, field and option value; how many are taken already is not its concern.
 *
 * @internal
 *
 * @phpstan-type OptionCounts array<string, array<string, array<string, int>>>
 */
final readonly class FormCapacities
{
    private const string ROW_FIELD_SEPARATOR = '.';

    /**
     * @param OptionCounts $options places per option value, for choice fields with a capacity on at least one option
     * @param array<string, array<string, array{string, string}>> $rowFields group and row field per key of an option
     *                                                                         field inside a repeatable group
     * @param array{string, string}|null $placeRows step uuid and name of the group whose rows are the places
     */
    private function __construct(
        private FormInterface $form,
        private array $options,
        private array $rowFields,
        private ?array $placeRows,
    ) {
    }

    public static function of(FormInterface $form): self
    {
        $placeGroup = $form->getAvailabilitySettings()->getPlacePerRowOf();
        $options = [];
        $rowFields = [];
        $placeRows = null;
        foreach ($form->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                $config = $field->getConfig();
                foreach (self::capacities($config) as $value => $places) {
                    $options[$step->getUuid()][$field->getName()][$value] = $places;
                }
                $rows = \is_array($config['rowFields'] ?? null) ? $config['rowFields'] : [];
                if ($rows !== [] && $field->getName() === $placeGroup) {
                    $placeRows = [$step->getUuid(), $field->getName()];
                }
                foreach ($rows as $rowField) {
                    if (! \is_array($rowField) || ! \is_string($rowField['name'] ?? null) || $rowField['name'] === '') {
                        continue;
                    }
                    $key = self::rowField($field->getName(), $rowField['name']);
                    foreach (self::capacities($rowField) as $value => $places) {
                        $options[$step->getUuid()][$key][$value] = $places;
                        $rowFields[$step->getUuid()][$key] = [$field->getName(), $rowField['name']];
                    }
                }
            }
        }

        return new self($form, $options, $rowFields, $placeRows);
    }

    /**
     * The key an option field inside a repeatable group has its places under.
     */
    public static function rowField(string $group, string $field): string
    {
        return $group . self::ROW_FIELD_SEPARATOR . $field;
    }

    public function hasOptionPlaces(): bool
    {
        return $this->options !== [];
    }

    /**
     * Whether a place is a row of a repeatable group rather than a registration.
     */
    public function countsRows(): bool
    {
        return $this->placeRows !== null;
    }

    /**
     * The places one registration takes: one, or one per row of the group whose rows are the places.
     *
     * @param array<string, mixed> $answers answers per step
     */
    public function places(array $answers): int
    {
        if ($this->placeRows === null) {
            return 1;
        }
        [$stepUuid, $group] = $this->placeRows;
        $stepAnswers = $answers[$stepUuid] ?? null;

        return \count(self::rows(\is_array($stepAnswers) ? ($stepAnswers[$group] ?? null) : null));
    }

    /**
     * @param iterable<array<string, mixed>> $submissions answers per step
     */
    public function placesTaken(iterable $submissions): int
    {
        $places = 0;
        foreach ($submissions as $answers) {
            $places += $this->places($answers);
        }

        return $places;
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
     * How many places of each option the given submissions take: one per chosen option, and one per row that
     * chooses it inside a repeatable group.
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
                foreach ($fields as $key => $places) {
                    foreach ($this->chosen($stepAnswers, (string) $stepUuid, (string) $key) as $value) {
                        if (isset($places[$value])) {
                            $counts[$stepUuid][$key][$value] = ($counts[$stepUuid][$key][$value] ?? 0) + 1;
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

    /**
     * @param array<mixed> $config
     *
     * @return array<string, int> places per option value
     */
    private static function capacities(array $config): array
    {
        $places = [];
        foreach (\is_array($config['options'] ?? null) ? $config['options'] : [] as $option) {
            if (\is_array($option) && \is_scalar($option['value'] ?? null) && is_numeric($option['capacity'] ?? null) && (int) $option['capacity'] >= 0) {
                $places[(string) $option['value']] = (int) $option['capacity'];
            }
        }

        return $places;
    }

    /**
     * The option values the answers of one step choose in the field or row field under the key, once per row.
     *
     * @param array<mixed> $stepAnswers
     *
     * @return list<string>
     */
    private function chosen(array $stepAnswers, string $stepUuid, string $key): array
    {
        $row = $this->rowFields[$stepUuid][$key] ?? null;
        if ($row === null) {
            return self::values($stepAnswers[$key] ?? null);
        }

        $chosen = [];
        foreach (self::rows($stepAnswers[$row[0]] ?? null) as $answers) {
            $chosen = [...$chosen, ...self::values($answers[$row[1]] ?? null)];
        }

        return $chosen;
    }

    /**
     * @return list<string>
     */
    private static function values(mixed $chosen): array
    {
        return array_values(array_map(strval(...), array_filter(\is_array($chosen) ? $chosen : [$chosen], \is_scalar(...))));
    }

    /**
     * The rows of a repeatable group's answer, ignoring anything that is not a numbered row.
     *
     * @return list<array<mixed>>
     */
    private static function rows(mixed $group): array
    {
        $rows = [];
        foreach (\is_array($group) ? $group : [] as $index => $row) {
            if (ctype_digit((string) $index) && \is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
