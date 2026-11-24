<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Form\Condition;

use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionEvaluatorInterface;

/**
 * @internal Form options for fields and options that have visibility rules.
 */
final readonly class ConditionalFieldOptions
{
    public function __construct(
        private ConditionEvaluatorInterface $evaluator,
        private ConditionRowAttributes $attributes,
    ) {
    }

    /**
     * Hidden fields stay rendered so the condition controller can reveal them, but are unmapped and unvalidated.
     *
     * @param array<string, mixed> $fieldOptions
     * @param array<string, mixed> $config
     * @param array<string, array<string, mixed>> $visibleAnswers
     * @return array<string, mixed>
     */
    public function hidden(array $fieldOptions, array $config = [], string $ownStep = '', array $visibleAnswers = []): array
    {
        return [
            ...$this->withOptionAttributes($fieldOptions, $this->attributes->forOptions($ownStep, $config, $visibleAnswers)),
            'mapped' => false,
            'required' => false,
            'constraints' => [],
        ];
    }

    /**
     * Marks options with a rule for the browser and rejects a submitted option whose rule is not met.
     *
     * @param array<string, mixed> $fieldOptions
     * @param array<string, mixed> $config
     * @param array<string, array<string, mixed>> $visibleAnswers answers embedded for the browser
     * @param \Closure(): array<string, array<string, mixed>> $answers answers at validation time
     * @return array<string, mixed>
     */
    public function withOptionRules(array $fieldOptions, array $config, string $ownStep, array $visibleAnswers, \Closure $answers): array
    {
        $optionAttributes = $this->attributes->forOptions($ownStep, $config, $visibleAnswers);
        if ($optionAttributes === []) {
            return $fieldOptions;
        }

        $fieldOptions = $this->withOptionAttributes($fieldOptions, $optionAttributes);
        $fieldOptions['constraints'] = [
            ...(\is_array($fieldOptions['constraints'] ?? null) ? $fieldOptions['constraints'] : []),
            new Callback(function (mixed $value, ExecutionContextInterface $context) use ($config, $answers): void {
                $hidden = $this->evaluator->hiddenOptionValues($config, $answers());
                $chosen = \is_array($value) ? $value : [$value];

                foreach ($chosen as $item) {
                    if (\is_scalar($item) && \in_array((string) $item, $hidden, true)) {
                        $context->buildViolation('yiggle_form_wizard.submission.validation.option_unavailable')
                            ->setTranslationDomain('yiggle_form_wizard')
                            ->addViolation();

                        return;
                    }
                }
            }),
        ];

        return $fieldOptions;
    }

    /**
     * @param array<string, mixed> $fieldOptions
     * @param array<string, array<string, string>> $optionAttributes
     * @return array<string, mixed>
     */
    private function withOptionAttributes(array $fieldOptions, array $optionAttributes): array
    {
        if ($optionAttributes !== []) {
            $fieldOptions['choice_attr'] = static fn (mixed $choice, mixed $key, mixed $value): array => $optionAttributes[(string) $value] ?? [];
        }

        return $fieldOptions;
    }
}
