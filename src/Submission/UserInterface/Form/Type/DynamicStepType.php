<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Shared\Application\Session\SubmissionFlowSession;
use Yiggle\Hive\Submission\Application\Flow\SubmissionFlowData;
use Yiggle\Hive\Submission\UserInterface\FieldType\WebsiteFieldTypes;
use Yiggle\Hive\Submission\UserInterface\Flow\FlowPrefill;
use Yiggle\Hive\Submission\UserInterface\Form\Condition\ConditionalFieldOptions;
use Yiggle\Hive\Submission\UserInterface\Form\Condition\ConditionContext;
use Yiggle\Hive\Submission\UserInterface\Form\Condition\ConditionRowAttributes;
use Yiggle\Hive\Submission\UserInterface\HttpCache\VisitorSession;

/**
 * @extends AbstractType<mixed>
 *
 * @internal
 */
final class DynamicStepType extends AbstractType
{
    public function __construct(
        private readonly FieldTypeRegistryInterface $registry,
        private readonly WebsiteFieldTypes $websiteTypes,
        private readonly RequestStack $requestStack,
        private readonly ConditionEvaluatorInterface $conditionEvaluator,
        private readonly ConditionRowAttributes $conditionRowAttributes,
        private readonly ConditionalFieldOptions $conditionalFieldOptions,
        private readonly FlowPrefill $prefill,
        private readonly FullOptionChoices $fullOptions = new FullOptionChoices(),
    ) {
    }

    #[\Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $step = $options['step'];
        $step instanceof Step || throw new \LogicException('The "step" option holds a step.');
        $stepFields = $this->orderedStepFields($step);
        $definitions = [];

        $savedAnswers = $this->savedAnswers($step);
        $visibility = $this->conditionEvaluator->visibleFields($step->getForm(), $savedAnswers);
        $visibleAnswers = $visibility->filter($savedAnswers);
        $context = new ConditionContext($visibleAnswers);
        [$suggested, $enforced] = $this->prefilledValues($step);
        $fullOptions = $this->fullOptions->of($step);

        foreach ($stepFields as $stepField) {
            $name = $stepField->getField()->getName();
            [$type, $fieldOptions] = $this->baseOptions($step, $stepField, $suggested, $enforced, $savedAnswers);
            $fieldOptions = $this->fullOptions->labelAndRefuse($fieldOptions, $fullOptions[$name] ?? []);
            if (is_a($type, RepeatableGroupType::class, true)) {
                $fieldOptions['full_options'] = $this->fullOptions->inRows($fullOptions, $name);
            }
            $definitions[$name] = [$type, $fieldOptions, $stepField];

            $hidden = ! $visibility->isVisible($step->getUuid(), $name);
            $builder->add($name, $type, $this->fullOptions->disable($this->fieldOptions($step, $stepField, $type, $fieldOptions, $context, $hidden), $fullOptions[$name] ?? []));
        }

        $hiddenOnSubmit = [];
        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) use ($step, $definitions, $context, $enforced, $fullOptions, &$hiddenOnSubmit): void {
            $hiddenOnSubmit = $this->applyRules($event, $step, $definitions, $context, $enforced, $fullOptions);
        });
        $builder->addEventListener(FormEvents::SUBMIT, static function (FormEvent $event) use ($enforced, &$hiddenOnSubmit): void {
            $data = $event->getData();
            if (\is_array($data)) {
                // Symfony does not map disabled fields back, so the enforced values are written here.
                $data = array_replace($data, $enforced);
                foreach ($hiddenOnSubmit as $name) {
                    unset($data[$name]);
                }
                $event->setData($data);
            }
        });
    }

    #[\Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('step');
        $resolver->setDefaults([
            'data_class' => null,
        ]);
    }

    /**
     * Names the posted fields and the theme blocks, which host templates and the website scripts rely on.
     */
    #[\Override]
    public function getBlockPrefix(): string
    {
        return 'hive_step';
    }

    /**
     * A field's form type and options before the visibility rules: label, required, width, and a value the link
     * enforces (locked) or suggests (only while the step has no saved answer).
     *
     * @param array<string, mixed> $suggested
     * @param array<string, mixed> $enforced
     * @param array<string, mixed> $savedAnswers
     *
     * @return array{class-string<FormTypeInterface<mixed>>, array<string, mixed>}
     */
    private function baseOptions(Step $step, StepField $stepField, array $suggested, array $enforced, array $savedAnswers): array
    {
        $field = $stepField->getField();
        $name = $field->getName();
        $config = $field->getConfig();
        $handler = $this->registry->get($field->getType());
        $website = $this->websiteTypes->get($field->getType());

        $options = $website->buildSymfonyOptions($config);
        $options['label'] = $config['label'] ?? $field->getLabel();
        $options['required'] = $stepField->isRequired();
        $options['constraints'] = $handler->getConstraints([
            ...$config,
            'required' => $stepField->isRequired(),
        ]);
        $options['row_attr'] = array_replace($options['row_attr'] ?? [], [
            'class' => trim(($options['row_attr']['class'] ?? '') . ' hive-field'),
            'data-hive-width' => $stepField->getWidth() ?: 12,
        ]);

        $saved = $savedAnswers[$step->getUuid()] ?? [];
        if (\array_key_exists($name, $enforced)) {
            $options['data'] = $enforced[$name];
            $options['disabled'] = true;
        } elseif (\array_key_exists($name, $suggested) && ! (\is_array($saved) && \array_key_exists($name, $saved))) {
            $options['data'] = $suggested[$name];
        }

        return [$website->getSymfonyType(), $options];
    }

    /**
     * Rebuilds the step's fields for the answers just posted; a hidden field loses its answer.
     *
     * @param array<string, array{class-string<FormTypeInterface<mixed>>, array<string, mixed>, StepField}> $definitions
     * @param array<string, mixed> $enforced
     * @param array<string, list<string>> $fullOptions
     *
     * @return list<string> the names of the hidden fields
     */
    private function applyRules(FormEvent $event, Step $step, array $definitions, ConditionContext $context, array $enforced, array $fullOptions): array
    {
        $data = $event->getData();
        // Disabled fields are not posted; their enforced value still drives the conditions.
        $data = array_replace(\is_array($data) ? $data : [], $enforced);

        $form = $event->getForm();
        $answers = $this->savedAnswers($step);
        $answers[$step->getUuid()] = $this->normalizedAnswers($form, $data);
        $visibility = $this->conditionEvaluator->visibleFields($step->getForm(), $answers);
        $context->answers = $visibility->filter($answers);

        $hidden = [];
        foreach ($definitions as $name => [$type, $fieldOptions, $stepField]) {
            $isHidden = ! $visibility->isVisible($step->getUuid(), $name);
            if ($isHidden) {
                $hidden[] = $name;
                unset($data[$name]);
            }

            $form->remove($name);
            $form->add($name, $type, $this->fullOptions->disable($this->fieldOptions($step, $stepField, $type, $fieldOptions, $context, $isHidden), $fullOptions[$name] ?? []));
        }
        $event->setData($data);

        return $hidden;
    }

    /**
     * @param array<string, mixed> $fieldOptions
     * @return array<string, mixed>
     */
    private function fieldOptions(Step $step, StepField $stepField, string $type, array $fieldOptions, ConditionContext $context, bool $hidden): array
    {
        $rowAttr = $fieldOptions['row_attr'] ?? [];
        $fieldOptions['row_attr'] = array_replace(\is_array($rowAttr) ? $rowAttr : [], $this->conditionRowAttributes->build($step->getUuid(), $stepField, $context->answers, $hidden));

        if (is_a($type, RepeatableGroupType::class, true)) {
            $fieldOptions['condition_context'] = $context;
            $fieldOptions['condition_step'] = $step->getUuid();
        }

        if ($hidden) {
            return $this->conditionalFieldOptions->hidden($fieldOptions, $stepField->getField()->getConfig(), $step->getUuid(), $context->answers);
        }

        return $this->conditionalFieldOptions->withOptionRules(
            $fieldOptions,
            $stepField->getField()->getConfig(),
            $step->getUuid(),
            $context->answers,
            static fn (): array => $context->answers,
        );
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function prefilledValues(Step $step): array
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null) {
            return [[], []];
        }

        $hiveForm = $step->getForm();

        return [
            $this->prefill->suggested($request, $hiveForm)[$step->getUuid()] ?? [],
            $this->prefill->enforced($request, $hiveForm)[$step->getUuid()] ?? [],
        ];
    }

    /**
     * @return list<StepField>
     */
    private function orderedStepFields(Step $step): array
    {
        $stepFields = $step->getStepFields();
        usort($stepFields, static fn (StepField $a, StepField $b): int => $a->getPosition() <=> $b->getPosition());

        return $stepFields;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function savedAnswers(Step $step): array
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null || ! VisitorSession::exists($request)) {
            return [];
        }

        $saved = $request->getSession()->get(SubmissionFlowSession::answersKey($step->getForm()->getUuid()), []);

        return SubmissionFlowData::fromArray(\is_array($saved) ? $saved : [])->steps;
    }

    /**
     * @param FormInterface<mixed> $form
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function normalizedAnswers(FormInterface $form, array $data): array
    {
        $answers = [];
        foreach ($form as $name => $field) {
            $value = $data[$name] ?? null;
            $config = $field->getConfig();
            if (\is_string($value) && $config->getOption('trim', false)) {
                $value = trim($value);
            }
            try {
                foreach (array_reverse($config->getViewTransformers()) as $transformer) {
                    $value = $transformer->reverseTransform($value);
                }
                foreach (array_reverse($config->getModelTransformers()) as $transformer) {
                    $value = $transformer->reverseTransform($value);
                }
                $answers[$name] = $value;
            } catch (TransformationFailedException) {
                $answers[$name] = null;
            }
        }

        return $answers;
    }
}
