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
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardStepInterface;
use Yiggle\FormWizardBundle\Infrastructure\FieldType\WizardFieldTypeRegistry;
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
    ) {
    }

    #[\Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var WizardStepInterface $step */
        $step = $options['wizard_step'];

        foreach ($step->getStepFields() as $stepField) {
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
            $builder->add($name, $type, $fieldOptions);
        }
        $hidden = [];
        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) use ($step, &$hidden): void {
            $data = $event->getData();
            if (! \is_array($data)) {
                $data = [];
            }
            $saved = $this->requestStack->getSession()->get('wizard_' . $step->getForm()->getUuid(), []);
            $answers = WizardFlowData::fromArray(\is_array($saved) ? $saved : [])->steps;
            $answers[$step->getUuid()] = $this->normalizedAnswers($event->getForm(), $data);
            $visibility = $this->conditionEvaluator->visibleFields($step->getForm(), $answers);
            foreach ($step->getStepFields() as $stepField) {
                $name = $stepField->getField()->getName();
                if (! $visibility->isVisible($step->getUuid(), $name)) {
                    $hidden[] = $name;
                    $event->getForm()->remove($name);
                    unset($data[$name]);
                }
            }
            $event->setData($data);
        });
        $builder->addEventListener(FormEvents::SUBMIT, static function (FormEvent $event) use (&$hidden): void {
            $data = $event->getData();
            if (\is_array($data)) {
                foreach ($hidden as $name) {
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
