<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Condition;

/**
 * @api
 */
final readonly class ConditionRule
{
    public function __construct(
        public ConditionFieldReference $field,
        public ConditionOperator $operator,
        public mixed $value = null,
    ) {
        $valid = match ($operator) {
            ConditionOperator::IsFilled, ConditionOperator::IsEmpty, ConditionOperator::IsChecked, ConditionOperator::IsNotChecked => $value === null,
            ConditionOperator::IsOneOf, ConditionOperator::IsNoneOf => \is_array($value) && array_is_list($value) && $value !== [] && array_all($value, self::isScalar(...)),
            ConditionOperator::GreaterThan, ConditionOperator::LessThan => (\is_int($value) || \is_float($value) || \is_string($value)) && is_numeric($value) && is_finite((float) $value),
            ConditionOperator::Is, ConditionOperator::IsNot => self::isScalar($value),
            ConditionOperator::Contains => \is_string($value) && trim($value) !== '',
        };
        if (! $valid) {
            throw new \InvalidArgumentException('Invalid value for the condition operator.');
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        if (! \is_array($data['field'] ?? null) || ! \is_string($data['operator'] ?? null)) {
            throw new \InvalidArgumentException('Invalid condition rule.');
        }
        $operator = ConditionOperator::tryFrom($data['operator']);
        if ($operator === null) {
            throw new \InvalidArgumentException('Unknown condition operator.');
        }

        return new self(ConditionFieldReference::fromArray($data['field']), $operator, $data['value'] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'field' => $this->field->toArray(),
            'operator' => $this->operator->value,
            'value' => $this->value,
        ];
    }

    private static function isScalar(mixed $value): bool
    {
        return \is_scalar($value) && (! \is_float($value) || is_finite($value));
    }
}
