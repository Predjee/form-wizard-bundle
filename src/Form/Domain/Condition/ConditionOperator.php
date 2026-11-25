<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Condition;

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
}
