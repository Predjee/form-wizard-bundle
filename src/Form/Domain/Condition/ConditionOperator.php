<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Condition;

/**
 * @api
 */
enum ConditionOperator: string
{
    case Is = 'is';
    case IsNot = 'is_not';
    case IsOneOf = 'is_one_of';
    case IsNoneOf = 'is_none_of';
    case IsFilled = 'is_filled';
    case IsEmpty = 'is_empty';
    case IsChecked = 'is_checked';
    case IsNotChecked = 'is_not_checked';
    case GreaterThan = 'greater_than';
    case LessThan = 'less_than';
    case Contains = 'contains';

    /**
     * Whether no answer can meet this operator and the other one at once, whatever the value.
     */
    public function isOppositeOf(self $other): bool
    {
        return match ($this) {
            self::IsFilled => $other === self::IsEmpty,
            self::IsEmpty => $other === self::IsFilled,
            self::IsChecked => $other === self::IsNotChecked,
            self::IsNotChecked => $other === self::IsChecked,
            default => false,
        };
    }
}
