<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Presentation\Web\Form\Condition;

use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardStepFieldInterface;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionSet;

/**
 * @internal Builds the row attributes the condition Stimulus controller reads.
 */
final readonly class ConditionRowAttributes
{
    /**
     * Marker for values the evaluator never matches; the controller treats any object this way.
     */
    private const array UNSUPPORTED = [
        'unsupported' => true,
    ];

    /**
     * Answers from other steps are embedded per field, limited to the sources its rules reference.
     *
     * @param array<string, array<string, mixed>> $visibleAnswers
     * @return array<string, string|bool>
     */
    public function build(string $stepUuid, WizardStepFieldInterface $stepField, array $visibleAnswers, bool $hidden): array
    {
        $attributes = [
            'data-yw-condition-step' => $stepUuid,
            'data-yw-condition-name' => $stepField->getField()->getName(),
        ];

        $conditions = $stepField->getConditions();
        if ($conditions !== null) {
            $attributes['data-yw-condition'] = json_encode([
                ...$conditions->toArray(),
                'external' => $this->externalAnswers($stepUuid, $conditions, $visibleAnswers),
            ], \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION);
        }

        if ($hidden) {
            $attributes['hidden'] = true;
        }

        return $attributes;
    }

    /**
     * @param array<string, array<string, mixed>> $visibleAnswers
     * @return array<string, array<string, mixed>>
     */
    private function externalAnswers(string $stepUuid, ConditionSet $conditions, array $visibleAnswers): array
    {
        $external = [];
        foreach ($conditions->rules as $rule) {
            $source = $rule->field;
            if ($source->stepUuid === $stepUuid || ! \array_key_exists($source->fieldName, $visibleAnswers[$source->stepUuid] ?? [])) {
                continue;
            }

            $external[$source->stepUuid][$source->fieldName] = $this->normalize($visibleAnswers[$source->stepUuid][$source->fieldName]);
        }

        return $external;
    }

    private function normalize(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if ($value === null || \is_string($value) || \is_bool($value) || \is_int($value) || (\is_float($value) && is_finite($value))) {
            return $value;
        }

        if (\is_array($value)) {
            if (array_is_list($value)) {
                return array_map($this->normalize(...), $value);
            }

            // A non-list array only satisfies "is filled"; a list with one unsupported item behaves the same in JS.
            return [self::UNSUPPORTED];
        }

        return self::UNSUPPORTED;
    }
}
