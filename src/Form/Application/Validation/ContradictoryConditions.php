<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Validation;

use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionRule;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionSet;

/**
 * Whether "all" visibility rules ask the impossible of one field, such as "is A" and "is B", so what they show
 * stays hidden. Mirrors `rulesContradict()` in `assets/admin/form/builder/definitionProblems.js`.
 *
 * @internal
 */
final class ContradictoryConditions
{
    private const array OPPOSITES = [
        [ConditionOperator::IsFilled, ConditionOperator::IsEmpty],
        [ConditionOperator::IsChecked, ConditionOperator::IsNotChecked],
    ];

    private function __construct()
    {
    }

    public static function contradict(?ConditionSet $conditions): bool
    {
        if ($conditions === null || $conditions->match !== 'all') {
            return false;
        }

        $rules = $conditions->rules;
        foreach ($rules as $index => $rule) {
            foreach (\array_slice($rules, $index + 1) as $other) {
                if (self::pairContradicts($rule, $other)) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function pairContradicts(ConditionRule $a, ConditionRule $b): bool
    {
        if ($a->field->stepUuid !== $b->field->stepUuid || $a->field->fieldName !== $b->field->fieldName) {
            return false;
        }

        foreach (self::OPPOSITES as $pair) {
            if ([$a->operator, $b->operator] === $pair || [$b->operator, $a->operator] === $pair) {
                return true;
            }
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
