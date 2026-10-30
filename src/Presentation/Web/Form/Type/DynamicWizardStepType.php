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
use Yiggle\FormWizardBundle\Application\Data\WizardFlowData;
use Yiggle\FormWizardBundle\Domain\Contract\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardStepFieldInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardStepInterface;
use Yiggle\FormWizardBundle\Infrastructure\FieldType\WizardFieldTypeRegistry;
use Yiggle\FormWizardBundle\Presentation\Web\Form\Condition\ConditionRowAttributes;
use Yiggle\FormWizardBundle\Presentation\Web\Form\Receipt\ReceiptTriggerDecider;

/**
 * @extends AbstractType<mixed>
 */
final class DynamicWizardStepType extends AbstractType
{
    public function __construct(
        private readonly WizardFieldTypeRegistry $registry,
        private readonly ReceiptTriggerDecider $receiptTriggerDecider,
        private readonly RequestStack $requestStack,
        private readonly ConditionEvaluatorInterface $conditionEvaluator,
        private readonly ConditionRowAttributes $conditionRowAttributes,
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

            if ($this->receiptTriggerDecider->shouldAttach($handler, $config)) {
                $fieldOptions['attr'] = $this->receiptTriggerDecider->withReceiptTriggerAttr($fieldOptions['attr'] ?? []);
            }

            /** @var class-string<FormTypeInterface<mixed>> $type */
            $type = $handler->getSymfonyType();
            $definitions[$name] = [$type, $fieldOptions, $stepField];

            $hidden = ! $visibility->isVisible($step->getUuid(), $name);
            $builder->add($name, $type, $this->fieldOptions($step, $stepField, $fieldOptions, $visibleAnswers, $hidden));
        }

        $hiddenOnSubmit = [];
        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) use ($step, $definitions, &$hiddenOnSubmit): void {
            $data = $event->getData();
            if (! \is_array($data)) {
                $data = [];
            }

            $form = $event->getForm();
            $answers = $this->savedAnswers($step);
            $answers[$step->getUuid()] = $this->normalizedAnswers($form, $data);
            $visibility = $this->conditionEvaluator->visibleFields($step->getForm(), $answers);
            $visibleAnswers = $visibility->filter($answers);

            foreach ($definitions as $name => [$type, $fieldOptions, $stepField]) {
                $hidden = ! $visibility->isVisible($step->getUuid(), $name);
                if ($hidden) {
                    $hiddenOnSubmit[] = $name;
                    unset($data[$name]);
                }

                $form->remove($name);
                $form->add($name, $type, $this->fieldOptions($step, $stepField, $fieldOptions, $visibleAnswers, $hidden));
            }

            $event->setData($data);
        });
        $builder->addEventListener(FormEvents::SUBMIT, static function (FormEvent $event) use (&$hiddenOnSubmit): void {
            $data = $event->getData();
            if (\is_array($data)) {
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
     * Hidden fields stay rendered so the condition controller can reveal them, but are unmapped and unvalidated.
     *
     * @param array<string, mixed> $fieldOptions
     * @param array<string, array<string, mixed>> $visibleAnswers
     * @return array<string, mixed>
     */
    private function fieldOptions(WizardStepInterface $step, WizardStepFieldInterface $stepField, array $fieldOptions, array $visibleAnswers, bool $hidden): array
    {
        /** @var array<string, mixed> $rowAttr */
        $rowAttr = $fieldOptions['row_attr'] ?? [];
        $fieldOptions['row_attr'] = array_replace($rowAttr, $this->conditionRowAttributes->build($step->getUuid(), $stepField, $visibleAnswers, $hidden));

        if (! $hidden) {
            return $fieldOptions;
        }

        return [
            ...$fieldOptions,
            'mapped' => false,
            'required' => false,
            'constraints' => [],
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
