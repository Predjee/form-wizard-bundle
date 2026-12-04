<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Condition;

use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\CoreFieldType;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FixedOptionsFieldTypeInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\WizardFieldTypeHandlerInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\WizardFieldTypeRegistryInterface;

/**
 * Per field type: the condition operators it supports and the kind of value a rule compares against
 * (`options`, `yes_no`, `number`, `date` or `text`). Shared by the condition builder and the export filters.
 *
 * @internal
 */
final readonly class ConditionFieldTypes
{
    public function __construct(
        private WizardFieldTypeRegistryInterface $registry,
    ) {
    }

    /**
     * Types with options of their own (FixedOptionsFieldTypeInterface) list the stored values under `choices`.
     *
     * @return array<string, array{operators: list<string>, values: string, choices?: list<string>}>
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
                'values' => $this->valueKind($key, $handler),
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

    private function valueKind(string $key, WizardFieldTypeHandlerInterface $handler): string
    {
        $symfonyType = $handler->getSymfonyType();

        return match (true) {
            $key === CoreFieldType::RADIO_WITH_PRICE => 'yes_no',
            is_a($symfonyType, ChoiceType::class, true) => 'options',
            is_a($symfonyType, NumberType::class, true), is_a($symfonyType, IntegerType::class, true) => 'number',
            is_a($symfonyType, DateType::class, true) => 'date',
            default => 'text',
        };
    }
}
