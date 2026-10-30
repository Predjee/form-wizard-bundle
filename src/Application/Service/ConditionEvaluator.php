<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Service;

use Yiggle\FormWizardBundle\Domain\Contract\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardStepFieldInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardStepInterface;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionRule;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionSet;
use Yiggle\FormWizardBundle\Domain\Model\Condition\VisibilityMap;

/** @internal */
final readonly class ConditionEvaluator implements ConditionEvaluatorInterface
{
    public function isSatisfied(ConditionSet $conditions, array $answers): bool
    {
        foreach ($conditions->rules as $rule) {
            if (! \is_array($answers[$rule->field->stepUuid] ?? null) || ! array_key_exists($rule->field->fieldName, $answers[$rule->field->stepUuid])) {
                return false;
            }
        }
        $matches = array_map(fn (ConditionRule $rule): bool => $this->matches($rule, $answers[$rule->field->stepUuid][$rule->field->fieldName]), $conditions->rules);

        return $conditions->match === 'all' ? ! \in_array(false, $matches, true) : \in_array(true, $matches, true);
    }

    public function visibleFields(WizardFormInterface $wizard, array $submittedData): VisibilityMap
    {
        $steps = iterator_to_array($wizard->getSteps(), false);
        usort($steps, static fn (WizardStepInterface $a, WizardStepInterface $b): int => $a->getPosition() <=> $b->getPosition());
        $visibility = [];
        $stepVisibility = [];
        $visibleAnswers = [];
        foreach ($steps as $step) {
            $stepUuid = $step->getUuid();
            $stepVisible = $step->getConditions() === null || $this->isSatisfied($step->getConditions(), $visibleAnswers);
            $stepVisibility[$stepUuid] = $stepVisible;
            $fields = $step->getStepFields();
            usort($fields, static fn (WizardStepFieldInterface $a, WizardStepFieldInterface $b): int => $a->getPosition() <=> $b->getPosition());
            foreach ($fields as $stepField) {
                $name = $stepField->getField()->getName();
                $conditions = $stepField->getConditions();
                $visible = $stepVisible && ($conditions === null || $this->isSatisfied($conditions, $visibleAnswers));
                $visibility[$stepUuid][$name] = $visible;
                if ($visible) {
                    $visibleAnswers[$stepUuid][$name] = $submittedData[$stepUuid][$name] ?? null;
                }
            }
        }

        return new VisibilityMap($visibility, $stepVisibility);
    }

    private function matches(ConditionRule $rule, mixed $answer): bool
    {
        if ($answer instanceof \DateTimeInterface) {
            $answer = $answer->format('Y-m-d');
        }
        if (! \is_scalar($answer) && ! \is_array($answer) && $answer !== null) {
            return false;
        }
        if ($rule->operator === ConditionOperator::IsFilled || $rule->operator === ConditionOperator::IsEmpty) {
            $empty = $answer === null || $answer === false || $answer === [] || (\is_string($answer) && trim($answer) === '');

            return $rule->operator === ConditionOperator::IsEmpty ? $empty : ! $empty;
        }
        if (\is_float($answer) && ! is_finite($answer)) {
            return false;
        }
        if (\is_array($answer) && (! array_is_list($answer) || ! array_all($answer, static fn (mixed $value): bool => \is_scalar($value) && (! \is_float($value) || is_finite($value))))) {
            return false;
        }

        return match ($rule->operator) {
            ConditionOperator::Is => $this->contains($answer, [$rule->value]),
            ConditionOperator::IsNot => ! $this->contains($answer, [$rule->value]),
            ConditionOperator::IsOneOf => $this->contains($answer, $rule->value),
            ConditionOperator::IsNoneOf => ! $this->contains($answer, $rule->value),
            ConditionOperator::IsChecked => \in_array($answer, [true, 1, '1', 'true', 'on'], true),
            ConditionOperator::IsNotChecked => \in_array($answer, [null, false, 0, '0', '', 'false', 'off'], true),
            ConditionOperator::GreaterThan => $this->isNumeric($answer) && $answer > $rule->value,
            ConditionOperator::LessThan => $this->isNumeric($answer) && $answer < $rule->value,
        };
    }

    /**
     * @param list<mixed> $expected
     */
    private function contains(mixed $answer, array $expected): bool
    {
        $values = \is_array($answer) ? $answer : [$answer];
        foreach ($values as $value) {
            foreach ($expected as $candidate) {
                if (\is_scalar($value) && \is_scalar($candidate) && $this->scalarString($value) === $this->scalarString($candidate)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function scalarString(string|int|float|bool $value): string
    {
        return \is_bool($value) ? ($value ? '1' : '0') : (string) $value;
    }

    private function isNumeric(mixed $value): bool
    {
        return (\is_int($value) || \is_float($value) || \is_string($value)) && is_numeric($value) && is_finite((float) $value);
    }
}
