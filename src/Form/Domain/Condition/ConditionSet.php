<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Condition;

/**
 * @api
 */
final readonly class ConditionSet
{
    /**
     * @param list<ConditionRule> $rules
     */
    public function __construct(
        public string $match = 'all',
        public array $rules = []
    ) {
        if (! \in_array($match, ['all', 'any'], true) || ! array_is_list($rules) || ! array_all($rules, self::isRule(...))) {
            throw new \InvalidArgumentException('Conditions require all or any and a flat list of rules.');
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        if (! \is_string($data['match'] ?? null) || ! \is_array($data['rules'] ?? null) || ! array_is_list($data['rules'])) {
            throw new \InvalidArgumentException('Invalid condition set.');
        }
        $rules = [];
        foreach ($data['rules'] as $rule) {
            if (! \is_array($rule)) {
                throw new \InvalidArgumentException('Invalid condition rule.');
            }
            $rules[] = ConditionRule::fromArray($rule);
        }

        return new self($data['match'], $rules);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'match' => $this->match,
            'rules' => array_map(static fn (ConditionRule $rule): array => $rule->toArray(), $this->rules),
        ];
    }

    /**
     * Whether "all" rules ask the impossible of one field, such as "is A" and "is B", so what they show stays hidden.
     * Mirrors `rulesContradict()` in `assets/admin/form/builder/definitionProblems.js`.
     */
    public function contradicts(): bool
    {
        if ($this->match !== 'all') {
            return false;
        }

        foreach ($this->rules as $index => $rule) {
            foreach (\array_slice($this->rules, $index + 1) as $other) {
                if (self::pairContradicts($rule, $other)) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function isRule(mixed $rule): bool
    {
        return $rule instanceof ConditionRule;
    }

    private static function pairContradicts(ConditionRule $a, ConditionRule $b): bool
    {
        if ($a->field->stepUuid !== $b->field->stepUuid || $a->field->fieldName !== $b->field->fieldName) {
            return false;
        }

        if ($a->operator->isOppositeOf($b->operator)) {
            return true;
        }

        if (! \is_scalar($a->value) || ! \is_scalar($b->value)) {
            return false;
        }
        $same = (string) $a->value === (string) $b->value;

        return match (true) {
            $a->operator === ConditionOperator::Is && $b->operator === ConditionOperator::Is => ! $same,
            $a->operator === ConditionOperator::Is && $b->operator === ConditionOperator::IsNot,
            $a->operator === ConditionOperator::IsNot && $b->operator === ConditionOperator::Is => $same,
            default => false,
        };
    }
}
