<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application\Validation;

use Yiggle\Hive\Form\Application\Validation\FormDefinitionCheckInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Shared\Application\Money\PriceValueProblems;

/**
 * Every price a field, one of its options or one of its row fields asks for can be charged.
 *
 * @internal
 */
final readonly class FieldPriceCheck implements FormDefinitionCheckInterface
{
    #[\Override]
    public function problems(FormInterface $form): array
    {
        $problems = [];
        foreach ($form->getOrderedSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $problems = [...$problems, ...$this->fieldProblems($stepField, \sprintf('step "%s"', $step->getTitle()))];
            }
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function fieldProblems(StepField $stepField, string $stepLabel): array
    {
        $field = $stepField->getField();
        $label = \sprintf('field "%s" in %s', $field->getLabel() ?: $field->getName(), $stepLabel);
        $config = $field->getConfig();

        $problems = [];
        foreach ($this->rows($config['options'] ?? null) as $option) {
            $optionLabel = \sprintf('option "%s" of %s', \is_scalar($option['label'] ?? null) ? $option['label'] : '?', $label);
            $problems = [...$problems, ...PriceValueProblems::of($option['price'] ?? null, $optionLabel)];
        }
        foreach ($this->rows($config['rowFields'] ?? null) as $row) {
            if (\is_string($row['name'] ?? null)) {
                $problems = [...$problems, ...PriceValueProblems::of($row['price'] ?? null, \sprintf('row field "%s" of %s', $row['name'], $label))];
            }
        }

        return [
            ...$problems,
            ...PriceValueProblems::of($config['price'] ?? null, $label),
            ...PriceValueProblems::of($stepField->getBasePrice(), $label),
        ];
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private function rows(mixed $list): array
    {
        return \is_array($list) ? array_values(array_filter($list, \is_array(...))) : [];
    }
}
