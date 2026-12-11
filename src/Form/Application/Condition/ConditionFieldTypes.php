<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Condition;

use Yiggle\Hive\Form\Domain\Condition\ConditionOperator;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\FieldType\FixedOptionsFieldTypeInterface;
use Yiggle\Hive\Form\Domain\FieldType\RowContainerFieldTypeInterface;

/**
 * Per field type: the condition operators it supports and the kind of value a rule compares against
 * (`options`, `yes_no`, `number`, `date` or `text`). Shared by the condition builder and the export filters.
 *
 * @internal
 */
final readonly class ConditionFieldTypes
{
    public function __construct(
        private FieldTypeRegistryInterface $registry,
    ) {
    }

    /**
     * Types with options of their own (FixedOptionsFieldTypeInterface) list the stored values under `choices`.
     *
     * @return array<string, array{operators: list<string>, values: string, answers: bool, rows: bool, choices?: list<string>}>
     */
    public function all(): array
    {
        $types = [];
        foreach ($this->registry->all() as $key => $handler) {
            $types[$key] = [
                'operators' => array_map(
                    static fn (ConditionOperator $operator): string => $operator->value,
                    array_values($handler->getSupportedConditionOperators()),
                ),
                'values' => $handler->getValueKind()->value,
                'answers' => $handler->takesAnswers(),
                'rows' => $handler instanceof RowContainerFieldTypeInterface,
            ];
            if ($handler instanceof FixedOptionsFieldTypeInterface) {
                $types[$key]['choices'] = $handler->getFixedOptionValues();
            }
        }

        return $types;
    }

    /**
     * The options a type brings itself, labelled in the given language; empty for types whose options the editor sets.
     *
     * @return list<array{value: string, label: string}>
     */
    public function fixedOptions(string $type, string $locale): array
    {
        $handler = $this->registry->has($type) ? $this->registry->get($type) : null;
        if (! $handler instanceof FixedOptionsFieldTypeInterface) {
            return [];
        }

        return array_map(static fn (string $value): array => [
            'value' => $value,
            'label' => $handler->getFixedOptionLabel($value, $locale),
        ], $handler->getFixedOptionValues());
    }
}
