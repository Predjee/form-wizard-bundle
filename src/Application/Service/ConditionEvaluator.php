<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Service;

use Yiggle\FormWizardBundle\Domain\Contract\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardStepFieldInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardStepInterface;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionFieldReference;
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
                    $visibleAnswers[$stepUuid][$name] = $this->sanitize($stepField->getField()->getConfig(), $submittedData[$stepUuid][$name] ?? null, $visibleAnswers);
                }
            }
        }

        return new VisibilityMap($visibility, $stepVisibility, $visibleAnswers);
    }

    public function visibleRowFields(array $rowFields, array $row, array $answers): array
    {
        $visible = [];
        $rowAnswers = [];
        foreach ($rowFields as $rowField) {
            if (! \is_array($rowField) || ! \is_string($rowField['name'] ?? null)) {
                continue;
            }

            $name = $rowField['name'];
            $context = $this->rowContext($answers, $rowAnswers);
            $conditions = $this->conditionsFrom($rowField['conditions'] ?? null);
            $visible[$name] = $conditions === null || $this->isSatisfied($conditions, $context);
            if ($visible[$name]) {
                $rowAnswers[$name] = $this->sanitize($rowField, $row[$name] ?? null, $context);
            }
        }

        return $visible;
    }

    public function hiddenOptionValues(array $config, array $answers): array
    {
        $options = $config['options'] ?? null;
        if (! \is_array($options)) {
            return [];
        }

        $hidden = [];
        foreach ($options as $option) {
            if (! \is_array($option) || ! isset($option['value']) || ! \is_scalar($option['value'])) {
                continue;
            }

            $conditions = $this->conditionsFrom($option['conditions'] ?? null);
            if ($conditions !== null && ! $this->isSatisfied($conditions, $answers)) {
                $hidden[] = (string) $option['value'];
            }
        }

        return $hidden;
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, array<string, mixed>> $answers
     */
    private function sanitize(array $config, mixed $value, array $answers): mixed
    {
        if (\is_array($config['rowFields'] ?? null) && \is_array($value)) {
            return $this->sanitizeRows($config['rowFields'], $value, $answers);
        }

        $hidden = $this->hiddenOptionValues($config, $answers);
        if ($hidden === []) {
            return $value;
        }

        $isHidden = static fn (mixed $item): bool => \is_scalar($item) && \in_array((string) $item, $hidden, true);
        if (\is_array($value)) {
            return array_values(array_filter($value, static fn (mixed $item): bool => ! $isHidden($item)));
        }

        return $isHidden($value) ? null : $value;
    }

    /**
     * @param array<mixed> $rowFields
     * @param array<mixed> $rows
     * @param array<string, array<string, mixed>> $answers
     * @return array<mixed>
     */
    private function sanitizeRows(array $rowFields, array $rows, array $answers): array
    {
        $result = [];
        foreach ($rows as $key => $row) {
            if (! \is_array($row)) {
                continue;
            }

            $rowAnswers = [];
            $clean = [];
            foreach ($rowFields as $rowField) {
                if (! \is_array($rowField) || ! \is_string($rowField['name'] ?? null)) {
                    continue;
                }

                $name = $rowField['name'];
                $context = $this->rowContext($answers, $rowAnswers);
                $conditions = $this->conditionsFrom($rowField['conditions'] ?? null);
                if ($conditions !== null && ! $this->isSatisfied($conditions, $context)) {
                    continue;
                }

                $rowAnswers[$name] = $this->sanitize($rowField, $row[$name] ?? null, $context);
                if (\array_key_exists($name, $row)) {
                    $clean[$name] = $rowAnswers[$name];
                }
            }

            $result[$key] = $clean;
        }

        return $result;
    }

    /**
     * @param array<string, array<string, mixed>> $answers
     * @param array<string, mixed> $rowAnswers
     * @return array<string, array<string, mixed>>
     */
    private function rowContext(array $answers, array $rowAnswers): array
    {
        return [
            ...$answers,
            ConditionFieldReference::CURRENT_ROW => $rowAnswers,
        ];
    }

    private function conditionsFrom(mixed $data): ?ConditionSet
    {
        if (! \is_array($data) || ($data['rules'] ?? []) === []) {
            return null;
        }

        try {
            /** @var array<string, mixed> $data */
            return ConditionSet::fromArray($data);
        } catch (\InvalidArgumentException) {
            return null;
        }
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
            ConditionOperator::Contains => \is_string($answer) && \is_string($rule->value) && mb_stripos($answer, trim($rule->value)) !== false,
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
