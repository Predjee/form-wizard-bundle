<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Form\Condition;

use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionSet;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;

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
    public function build(string $stepUuid, WizardStepField $stepField, array $visibleAnswers, bool $hidden): array
    {
        return $this->forField($stepUuid, $stepField->getField()->getName(), $stepField->getConditions(), $visibleAnswers, $hidden);
    }

    /**
     * @param array<string, array<string, mixed>> $visibleAnswers
     * @return array<string, string|bool>
     */
    public function forRowField(string $stepUuid, string $name, ?ConditionSet $conditions, array $visibleAnswers, bool $hidden): array
    {
        return [
            ...$this->forField(ConditionFieldReference::CURRENT_ROW, $name, $conditions, $this->withoutStep($visibleAnswers, $stepUuid), $hidden),
            'data-yw-condition-row' => true,
        ];
    }

    /**
     * Per-option attributes for `choice_attr`, keyed by option value.
     *
     * @param array<string, mixed> $config
     * @param array<string, array<string, mixed>> $visibleAnswers
     * @return array<string, array<string, string>>
     */
    public function forOptions(string $ownStep, array $config, array $visibleAnswers): array
    {
        $attributes = [];
        foreach (\is_array($config['options'] ?? null) ? $config['options'] : [] as $option) {
            if (! \is_array($option) || ! isset($option['value']) || ! \is_scalar($option['value']) || ! \is_array($option['conditions'] ?? null) || ($option['conditions']['rules'] ?? []) === []) {
                continue;
            }

            try {
                /** @var array<string, mixed> $data */
                $data = $option['conditions'];
                $conditions = ConditionSet::fromArray($data);
            } catch (\InvalidArgumentException) {
                continue;
            }

            $attributes[(string) $option['value']] = [
                'data-yw-option-condition' => $this->encode($ownStep, $conditions, $visibleAnswers),
            ];
        }

        return $attributes;
    }

    /**
     * Rules of one later step, so the browser can show or hide it in the step overview.
     *
     * @param array<string, array<string, mixed>> $visibleAnswers
     */
    public function forStep(string $ownStep, ConditionSet $conditions, array $visibleAnswers): string
    {
        return $this->encode($ownStep, $conditions, $visibleAnswers);
    }

    /**
     * Rules of the later steps, so the browser can show "Finish" instead of "Next" when all of them are skipped.
     *
     * @param list<ConditionSet> $laterSteps
     * @param array<string, array<string, mixed>> $visibleAnswers
     */
    public function forLaterSteps(string $ownStep, array $laterSteps, array $visibleAnswers): string
    {
        $external = [];
        foreach ($laterSteps as $conditions) {
            $external = array_replace_recursive($external, $this->externalAnswers($ownStep, $conditions, $visibleAnswers));
        }

        return json_encode([
            'steps' => array_map(static fn (ConditionSet $conditions): array => $conditions->toArray(), $laterSteps),
            'external' => $external,
        ], \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * @param array<string, array<string, mixed>> $visibleAnswers
     * @return array<string, string|bool>
     */
    private function forField(string $stepUuid, string $name, ?ConditionSet $conditions, array $visibleAnswers, bool $hidden): array
    {
        $attributes = [
            'data-yw-condition-step' => $stepUuid,
            'data-yw-condition-name' => $name,
        ];

        if ($conditions !== null) {
            $attributes['data-yw-condition'] = $this->encode($stepUuid, $conditions, $visibleAnswers);
        }

        if ($hidden) {
            $attributes['hidden'] = true;
        }

        return $attributes;
    }

    /**
     * @param array<string, array<string, mixed>> $visibleAnswers
     */
    private function encode(string $ownStep, ConditionSet $conditions, array $visibleAnswers): string
    {
        return json_encode([
            ...$conditions->toArray(),
            'external' => $this->externalAnswers($ownStep, $conditions, $visibleAnswers),
        ], \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * Inside a row the current step's fields are read from the page, so only other steps are embedded.
     *
     * @param array<string, array<string, mixed>> $visibleAnswers
     * @return array<string, array<string, mixed>>
     */
    private function withoutStep(array $visibleAnswers, string $stepUuid): array
    {
        unset($visibleAnswers[$stepUuid]);

        return $visibleAnswers;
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
            if ($source->stepUuid === $stepUuid || $source->stepUuid === ConditionFieldReference::CURRENT_ROW || ! \array_key_exists($source->fieldName, $visibleAnswers[$source->stepUuid] ?? [])) {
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
