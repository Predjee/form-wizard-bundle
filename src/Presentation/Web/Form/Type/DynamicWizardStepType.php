<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Presentation\Web\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Application\Commerce\Discount\DiscountResolver;
use Yiggle\FormWizardBundle\Application\Data\WizardFlowData;
use Yiggle\FormWizardBundle\Application\Service\CapacityService;
use Yiggle\FormWizardBundle\Domain\Contract\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardStepFieldInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardStepInterface;
use Yiggle\FormWizardBundle\Infrastructure\FieldType\WizardFieldTypeRegistry;
use Yiggle\FormWizardBundle\Presentation\Web\Commerce\Form\DiscountCodeField;
use Yiggle\FormWizardBundle\Presentation\Web\Commerce\Form\ReceiptTriggerDecider;
use Yiggle\FormWizardBundle\Presentation\Web\Form\Condition\ConditionalFieldOptions;
use Yiggle\FormWizardBundle\Presentation\Web\Form\Condition\ConditionContext;
use Yiggle\FormWizardBundle\Presentation\Web\Form\Condition\ConditionRowAttributes;
use Yiggle\FormWizardBundle\Presentation\Web\Service\WizardPrefill;

/**
 * @extends AbstractType<mixed>
 */
final class DynamicWizardStepType extends AbstractType
{
    public function __construct(
        private readonly WizardFieldTypeRegistry $registry,
        private readonly ?ReceiptTriggerDecider $receiptTriggerDecider,
        private readonly RequestStack $requestStack,
        private readonly ConditionEvaluatorInterface $conditionEvaluator,
        private readonly ConditionRowAttributes $conditionRowAttributes,
        private readonly ConditionalFieldOptions $conditionalFieldOptions,
        private readonly WizardPrefill $prefill,
        private readonly ?DiscountCodeField $discountCodeField,
        private readonly ?CapacityService $capacity = null,
        private readonly ?TranslatorInterface $translator = null,
    ) {
    }

    #[\Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var WizardStepInterface $step */
        $step = $options['wizard_step'];
        $stepFields = $this->orderedStepFields($step);
        $definitions = [];

        $savedAnswers = $this->savedAnswers($step);
        $visibility = $this->conditionEvaluator->visibleFields($step->getForm(), $savedAnswers);
        $visibleAnswers = $visibility->filter($savedAnswers);
        $context = new ConditionContext($visibleAnswers);
        [$suggested, $enforced] = $this->prefilledValues($step);
        $fullOptions = $this->capacity?->fullOptions($step->getForm())[$step->getUuid()] ?? [];

        foreach ($stepFields as $stepField) {
            $wizardField = $stepField->getField();
            $name = $wizardField->getName();
            $config = $wizardField->getConfig();
            $handler = $this->registry->get($wizardField->getType());

            $fieldOptions = $handler->buildSymfonyOptions($config);
            $fieldOptions['label'] = $config['label'] ?? $wizardField->getLabel();
            $fieldOptions['required'] = $stepField->isRequired();
            $fieldOptions['constraints'] = $handler->getConstraints([
                ...$config,
                'required' => $stepField->isRequired(),
            ]);

            $col = $stepField->getWidth() ?: 12;
            $fieldOptions['row_attr'] = array_replace($fieldOptions['row_attr'] ?? [], [
                'class' => trim(($fieldOptions['row_attr']['class'] ?? '') . ' yw-field'),
                'data-yw-width' => $col,
            ]);

            if (\array_key_exists($name, $enforced)) {
                $fieldOptions['data'] = $enforced[$name];
                $fieldOptions['disabled'] = true;
            } elseif (\array_key_exists($name, $suggested) && ! \array_key_exists($name, $savedAnswers[$step->getUuid()] ?? [])) {
                $fieldOptions['data'] = $suggested[$name];
            }

            if ($this->receiptTriggerDecider?->shouldAttach($handler, $config) === true) {
                $fieldOptions['attr'] = $this->receiptTriggerDecider->withReceiptTriggerAttr($fieldOptions['attr'] ?? []);
            }

            if (($fullOptions[$name] ?? []) !== []) {
                $fieldOptions = $this->withFullOptions($fieldOptions, $fullOptions[$name]);
            }

            /** @var class-string<FormTypeInterface<mixed>> $type */
            $type = $handler->getSymfonyType();
            $definitions[$name] = [$type, $fieldOptions, $stepField];

            $hidden = ! $visibility->isVisible($step->getUuid(), $name);
            $builder->add($name, $type, $this->disableFull($this->fieldOptions($step, $stepField, $type, $fieldOptions, $context, $hidden), $fullOptions[$name] ?? []));
        }

        $wizard = $step->getForm();
        if ($this->discountCodeField !== null && $wizard->getPaymentSettings()->isDiscountCodesEnabled() && $this->isLastStep($step)) {
            [$type, $options] = $this->discountCodeField->definition($wizard);
            $builder->add(DiscountResolver::CODE_FIELD, $type, $options);
        }

        $hiddenOnSubmit = [];
        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) use ($step, $definitions, $context, $enforced, $fullOptions, &$hiddenOnSubmit): void {
            $data = $event->getData();
            if (! \is_array($data)) {
                $data = [];
            }
            // Disabled fields are not posted; their enforced value still drives the conditions.
            $data = array_replace($data, $enforced);

            $form = $event->getForm();
            $answers = $this->savedAnswers($step);
            $answers[$step->getUuid()] = $this->normalizedAnswers($form, $data);
            $visibility = $this->conditionEvaluator->visibleFields($step->getForm(), $answers);
            $context->answers = $visibility->filter($answers);

            foreach ($definitions as $name => [$type, $fieldOptions, $stepField]) {
                $hidden = ! $visibility->isVisible($step->getUuid(), $name);
                if ($hidden) {
                    $hiddenOnSubmit[] = $name;
                    unset($data[$name]);
                }

                $form->remove($name);
                $form->add($name, $type, $this->disableFull($this->fieldOptions($step, $stepField, $type, $fieldOptions, $context, $hidden), $fullOptions[$name] ?? []));
            }

            $event->setData($data);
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
        $resolver->setRequired('wizard_step');
        $resolver->setDefaults([
            'data_class' => null,
        ]);
    }

    /**
     * @param array<string, mixed> $fieldOptions
     * @return array<string, mixed>
     */
    private function fieldOptions(WizardStepInterface $step, WizardStepFieldInterface $stepField, string $type, array $fieldOptions, ConditionContext $context, bool $hidden): array
    {
        /** @var array<string, mixed> $rowAttr */
        $rowAttr = $fieldOptions['row_attr'] ?? [];
        $fieldOptions['row_attr'] = array_replace($rowAttr, $this->conditionRowAttributes->build($step->getUuid(), $stepField, $context->answers, $hidden));

        if (is_a($type, WizardRepeatableGroupType::class, true)) {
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
     * Full options stay visible but cannot be chosen, and the server refuses them whatever is posted.
     *
     * @param array<string, mixed> $fieldOptions
     * @param list<string> $full
     * @return array<string, mixed>
     */
    private function withFullOptions(array $fieldOptions, array $full): array
    {
        $suffix = $this->translator?->trans('yiggle_form_wizard.capacity.option_full_label', [], 'yiggle_form_wizard') ?? 'Full';
        $fieldOptions['choice_label'] = static fn (mixed $choice, string $label, string $value): string => \in_array($value, $full, true) ? $label . ' – ' . $suffix : $label;
        $fieldOptions['constraints'][] = new Assert\Callback(function (mixed $value, ExecutionContextInterface $context) use ($full): void {
            foreach (\is_array($value) ? $value : [$value] as $chosen) {
                if (\is_scalar($chosen) && \in_array((string) $chosen, $full, true)) {
                    $context->addViolation($this->translator?->trans('yiggle_form_wizard.capacity.option_full', [], 'yiggle_form_wizard') ?? 'This option is full.');

                    return;
                }
            }
        });

        return $fieldOptions;
    }

    /**
     * @param array<string, mixed> $options
     * @param list<string> $full
     * @return array<string, mixed>
     */
    private function disableFull(array $options, array $full): array
    {
        if ($full === []) {
            return $options;
        }

        $attributes = $options['choice_attr'] ?? [];
        $options['choice_attr'] = static function (mixed $choice, string $label, string $value) use ($attributes, $full): array {
            $attr = \is_callable($attributes) ? $attributes($choice, $label, $value) : ($attributes[$label] ?? []);
            if (\in_array($value, $full, true)) {
                $attr['disabled'] = 'disabled';
            }

            return \is_array($attr) ? $attr : [];
        };

        return $options;
    }

    private function isLastStep(WizardStepInterface $step): bool
    {
        $positions = array_map(static fn (WizardStepInterface $other): int => $other->getPosition(), iterator_to_array($step->getForm()->getSteps(), false));

        return $positions === [] || $step->getPosition() >= max($positions);
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function prefilledValues(WizardStepInterface $step): array
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null) {
            return [[], []];
        }

        $wizard = $step->getForm();

        return [
            $this->prefill->suggested($request, $wizard)[$step->getUuid()] ?? [],
            $this->prefill->enforced($request, $wizard)[$step->getUuid()] ?? [],
        ];
    }

    /**
     * @return list<WizardStepFieldInterface>
     */
    private function orderedStepFields(WizardStepInterface $step): array
    {
        $stepFields = $step->getStepFields();
        usort($stepFields, static fn (WizardStepFieldInterface $a, WizardStepFieldInterface $b): int => $a->getPosition() <=> $b->getPosition());

        return $stepFields;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function savedAnswers(WizardStepInterface $step): array
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null || ! $request->hasSession()) {
            return [];
        }

        $saved = $request->getSession()->get('wizard_' . $step->getForm()->getUuid(), []);

        return WizardFlowData::fromArray(\is_array($saved) ? $saved : [])->steps;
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
