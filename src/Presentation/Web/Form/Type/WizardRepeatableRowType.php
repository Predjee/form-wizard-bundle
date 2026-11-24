<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Presentation\Web\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Yiggle\FormWizardBundle\Domain\Contract\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionFieldReference;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionSet;
use Yiggle\FormWizardBundle\Infrastructure\FieldType\WizardFieldTypeRegistry;
use Yiggle\FormWizardBundle\Presentation\Web\Commerce\Form\ReceiptTriggerDecider;
use Yiggle\FormWizardBundle\Presentation\Web\Form\Condition\ConditionalFieldOptions;
use Yiggle\FormWizardBundle\Presentation\Web\Form\Condition\ConditionContext;
use Yiggle\FormWizardBundle\Presentation\Web\Form\Condition\ConditionRowAttributes;

/**
 * @extends AbstractType<mixed>
 */
final class WizardRepeatableRowType extends AbstractType
{
    public function __construct(
        private readonly WizardFieldTypeRegistry $registry,
        private readonly ?ReceiptTriggerDecider $receiptTriggerDecider,
        private readonly ConditionEvaluatorInterface $evaluator,
        private readonly ConditionRowAttributes $attributes,
        private readonly ConditionalFieldOptions $fieldOptions,
    ) {
    }

    #[\Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var list<array<string, mixed>> $rowFieldConfigs */
        $rowFieldConfigs = $options['row_fields_config'];
        $definitions = [];

        foreach ($rowFieldConfigs as $fieldConfig) {
            $type = (string) ($fieldConfig['type'] ?? '');
            $name = (string) ($fieldConfig['name'] ?? '');

            if ($type === '' || $name === '' || ! $this->registry->has($type)) {
                continue;
            }

            $handler = $this->registry->get($type);

            $opts = $handler->buildSymfonyOptions($fieldConfig);
            $opts['label'] = $fieldConfig['label'] ?? $opts['label'] ?? $name;
            $opts['required'] = (bool) ($fieldConfig['required'] ?? $opts['required'] ?? false);
            $opts['constraints'] = $handler->getConstraints($fieldConfig);

            $width = (int) ($fieldConfig['width'] ?? 12);
            $opts['row_attr'] = array_merge($opts['row_attr'] ?? [], [
                'data-yw-width' => $width,
                'class' => trim(($opts['row_attr']['class'] ?? '') . ' yw-field-wrapper'),
            ]);

            $opts['attr'] ??= [];
            $opts['attr'] = array_merge($opts['attr'], [
                'data-yw-width' => $width,
            ]);

            if ($this->receiptTriggerDecider?->shouldAttach($handler, $fieldConfig) === true) {
                $opts['attr'] = $this->receiptTriggerDecider->withReceiptTriggerAttr($opts['attr']);
            }

            /** @var class-string<FormTypeInterface<mixed>> $symfonyType */
            $symfonyType = $handler->getSymfonyType();
            $definitions[$name] = [$symfonyType, $opts, $fieldConfig];
            $builder->add($name, $symfonyType, $opts);
        }

        $context = $options['condition_context'];
        $step = $options['condition_step'];
        if (! $context instanceof ConditionContext || ! \is_string($step) || ! $this->hasRules($rowFieldConfigs)) {
            return;
        }

        $hiddenOnSubmit = [];
        $apply = function (FormEvent $event, bool $submitted) use ($definitions, $rowFieldConfigs, $context, $step, &$hiddenOnSubmit): void {
            $row = $event->getData();
            $row = \is_array($row) ? $row : [];
            $visible = $this->evaluator->visibleRowFields($rowFieldConfigs, $row, $context->answers);
            $rowAnswers = [];
            $hiddenOnSubmit = [];

            foreach ($definitions as $name => [$type, $opts, $fieldConfig]) {
                $hidden = ! ($visible[$name] ?? true);
                $answersHere = [
                    ...$context->answers,
                    ConditionFieldReference::CURRENT_ROW => $rowAnswers,
                ];

                /** @var array<string, mixed> $rowAttr */
                $rowAttr = $opts['row_attr'];
                $opts['row_attr'] = array_replace($rowAttr, $this->attributes->forRowField($step, $name, $this->conditionsOf($fieldConfig), $context->answers, $hidden));

                if ($hidden) {
                    $opts = $this->fieldOptions->hidden($opts, $fieldConfig, ConditionFieldReference::CURRENT_ROW, $context->answers);
                    $hiddenOnSubmit[] = $name;
                    if ($submitted) {
                        unset($row[$name]);
                    }
                } else {
                    $opts = $this->fieldOptions->withOptionRules($opts, $fieldConfig, ConditionFieldReference::CURRENT_ROW, $context->answers, static fn (): array => $answersHere);
                    $rowAnswers[$name] = $row[$name] ?? null;
                }

                $event->getForm()->remove($name);
                $event->getForm()->add($name, $type, $opts);
            }

            if ($submitted) {
                $event->setData($row);
            }
        };

        $builder->addEventListener(FormEvents::PRE_SET_DATA, static fn (FormEvent $event) => $apply($event, false));
        $builder->addEventListener(FormEvents::PRE_SUBMIT, static fn (FormEvent $event) => $apply($event, true));
        $builder->addEventListener(FormEvents::SUBMIT, static function (FormEvent $event) use (&$hiddenOnSubmit): void {
            $row = $event->getData();
            if (\is_array($row)) {
                $event->setData(array_diff_key($row, array_flip($hiddenOnSubmit)));
            }
        });
    }

    #[\Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('row_fields_config');

        $resolver->setDefaults([
            'translation_domain' => 'yiggle_form_wizard',
            'data_class' => null,
            'required' => false,
            'compound' => true,
            'condition_context' => null,
            'condition_step' => null,
        ]);

        $resolver->setAllowedTypes('row_fields_config', 'array');
    }

    /**
     * @param list<array<string, mixed>> $rowFieldConfigs
     */
    private function hasRules(array $rowFieldConfigs): bool
    {
        foreach ($rowFieldConfigs as $fieldConfig) {
            if ($this->conditionsOf($fieldConfig) !== null) {
                return true;
            }

            foreach (\is_array($fieldConfig['options'] ?? null) ? $fieldConfig['options'] : [] as $option) {
                if (\is_array($option) && ($option['conditions']['rules'] ?? []) !== []) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $fieldConfig
     */
    private function conditionsOf(array $fieldConfig): ?ConditionSet
    {
        $data = $fieldConfig['conditions'] ?? null;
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
}
