<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\Hive\Form\Domain\Condition\ConditionSet;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Submission\UserInterface\FieldType\WebsiteFieldTypes;
use Yiggle\Hive\Submission\UserInterface\Form\Condition\ConditionalFieldOptions;
use Yiggle\Hive\Submission\UserInterface\Form\Condition\ConditionContext;
use Yiggle\Hive\Submission\UserInterface\Form\Condition\ConditionRowAttributes;

/**
 * @extends AbstractType<mixed>
 *
 * @internal
 */
final class RepeatableRowType extends AbstractType
{
    public function __construct(
        private readonly FieldTypeRegistryInterface $registry,
        private readonly WebsiteFieldTypes $websiteTypes,
        private readonly ConditionEvaluatorInterface $evaluator,
        private readonly ConditionRowAttributes $attributes,
        private readonly ConditionalFieldOptions $fieldOptions,
        private readonly FullOptionChoices $fullOptions,
    ) {
    }

    #[\Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $rowFieldConfigs = array_values(array_filter(\is_array($options['row_fields_config']) ? $options['row_fields_config'] : [], \is_array(...)));
        $full = $options['full_options'];
        $definitions = $this->addFields($builder, $rowFieldConfigs, $full);

        $context = $options['condition_context'];
        $step = $options['condition_step'];
        if (! $context instanceof ConditionContext || ! \is_string($step) || ! $this->hasRules($rowFieldConfigs)) {
            return;
        }

        $hiddenOnSubmit = [];
        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) use ($definitions, $rowFieldConfigs, $context, $step, $full, &$hiddenOnSubmit): void {
            $hiddenOnSubmit = $this->applyRules($event, false, $definitions, $rowFieldConfigs, $context, $step, $full);
        });
        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) use ($definitions, $rowFieldConfigs, $context, $step, $full, &$hiddenOnSubmit): void {
            $hiddenOnSubmit = $this->applyRules($event, true, $definitions, $rowFieldConfigs, $context, $step, $full);
        });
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
            'translation_domain' => 'yiggle_hive',
            'data_class' => null,
            'required' => false,
            'compound' => true,
            'condition_context' => null,
            'condition_step' => null,
            'full_options' => [],
        ]);

        $resolver->setAllowedTypes('row_fields_config', 'array');
        $resolver->setAllowedTypes('full_options', 'array');
    }

    /**
     * Names the posted fields and the theme blocks, which host templates and the website scripts rely on.
     */
    #[\Override]
    public function getBlockPrefix(): string
    {
        return 'hive_repeatable_row';
    }

    /**
     * @param FormBuilderInterface<mixed> $builder
     * @param list<array<string, mixed>> $rowFieldConfigs
     * @param array<string, list<string>> $full full option values per row field name
     *
     * @return array<string, array{class-string<FormTypeInterface<mixed>>, array<string, mixed>, array<string, mixed>}> per field name its form type, options and config
     */
    private function addFields(FormBuilderInterface $builder, array $rowFieldConfigs, array $full): array
    {
        $definitions = [];
        foreach ($rowFieldConfigs as $fieldConfig) {
            $type = (string) ($fieldConfig['type'] ?? '');
            $name = (string) ($fieldConfig['name'] ?? '');
            if ($type === '' || $name === '' || ! $this->registry->has($type)) {
                continue;
            }

            $handler = $this->registry->get($type);
            $website = $this->websiteTypes->get($type);
            $opts = $website->buildSymfonyOptions($fieldConfig);
            $opts['label'] = $fieldConfig['label'] ?? $opts['label'] ?? $name;
            $opts['required'] = (bool) ($fieldConfig['required'] ?? $opts['required'] ?? false);
            $opts['constraints'] = $handler->getConstraints($fieldConfig);
            $width = (int) ($fieldConfig['width'] ?? 12);
            $opts['row_attr'] = array_merge($opts['row_attr'] ?? [], [
                'data-hive-width' => $width,
                'class' => trim(($opts['row_attr']['class'] ?? '') . ' hive-field-wrapper'),
            ]);
            $opts['attr'] = array_merge($opts['attr'] ?? [], [
                'data-hive-width' => $width,
            ]);
            $opts = $this->fullOptions->labelAndRefuse($opts, $full[$name] ?? []);

            $symfonyType = $website->getSymfonyType();
            $definitions[$name] = [$symfonyType, $opts, $fieldConfig];
            $builder->add($name, $symfonyType, $this->fullOptions->disable($opts, $full[$name] ?? []));
        }

        return $definitions;
    }

    /**
     * Rebuilds the row's fields for what the row and the earlier answers show; a submitted hidden field loses its
     * answer.
     *
     * @param array<string, array{class-string<FormTypeInterface<mixed>>, array<string, mixed>, array<string, mixed>}> $definitions
     * @param list<array<string, mixed>> $rowFieldConfigs
     * @param array<string, list<string>> $full full option values per row field name
     *
     * @return list<string> the names of the hidden fields
     */
    private function applyRules(FormEvent $event, bool $submitted, array $definitions, array $rowFieldConfigs, ConditionContext $context, string $step, array $full): array
    {
        $row = $event->getData();
        $row = \is_array($row) ? $row : [];
        $visible = $this->evaluator->visibleRowFields($rowFieldConfigs, $row, $context->answers);
        $rowAnswers = [];
        $hidden = [];

        foreach ($definitions as $name => [$type, $opts, $fieldConfig]) {
            $isHidden = ! ($visible[$name] ?? true);
            $answersHere = [
                ...$context->answers,
                ConditionFieldReference::CURRENT_ROW => $rowAnswers,
            ];

            $rowAttr = $opts['row_attr'];
            $opts['row_attr'] = array_replace(\is_array($rowAttr) ? $rowAttr : [], $this->attributes->forRowField($step, $name, $this->conditionsOf($fieldConfig), $context->answers, $isHidden));

            if ($isHidden) {
                $opts = $this->fieldOptions->hidden($opts, $fieldConfig, ConditionFieldReference::CURRENT_ROW, $context->answers);
                $hidden[] = $name;
                if ($submitted) {
                    unset($row[$name]);
                }
            } else {
                $opts = $this->fieldOptions->withOptionRules($opts, $fieldConfig, ConditionFieldReference::CURRENT_ROW, $context->answers, static fn (): array => $answersHere);
                $rowAnswers[$name] = $row[$name] ?? null;
            }

            $event->getForm()->remove($name);
            $event->getForm()->add($name, $type, $this->fullOptions->disable($opts, $full[$name] ?? []));
        }

        if ($submitted) {
            $event->setData($row);
        }

        return $hidden;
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
            return ConditionSet::fromArray($data);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }
}
