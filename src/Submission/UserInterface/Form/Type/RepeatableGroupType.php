<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Yiggle\Hive\Form\Domain\Model\FieldConfig;

/**
 * @extends AbstractType<mixed>
 *
 * @internal
 */
final class RepeatableGroupType extends AbstractType
{
    #[\Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $minimumRows = max(1, FieldConfig::of($options['fields_config'])->int('minRows', 0));

        // Runs before the collection builds its rows, so the first rows are in the HTML and do not wait for JavaScript.
        $builder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event) use ($minimumRows): void {
            $rows = $event->getData();
            if (! \is_array($rows) || $rows === []) {
                $event->setData(array_fill(0, $minimumRows, []));
            }
        }, 1);
    }

    #[\Override]
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['fields_config'] = $options['fields_config'];
    }

    #[\Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('fields_config');

        $resolver->setDefaults([
            'entry_type' => RepeatableRowType::class,
            'allow_add' => true,
            'allow_delete' => true,
            'prototype' => true,
            'prototype_name' => '__name__',
            'by_reference' => false,
            'data_class' => null,
            'compound' => true,
            'empty_data' => static fn (): array => [[]],
            'condition_context' => null,
            'condition_step' => null,
            'full_options' => [],
            'entry_options' => static fn (Options $options): array => [
                'row_fields_config' => $options['fields_config']['rowFields'] ?? [],
                'full_options' => $options['full_options'],
                'condition_context' => $options['condition_context'],
                'condition_step' => $options['condition_step'],
            ],
        ]);
    }

    #[\Override]
    public function getParent(): string
    {
        return CollectionType::class;
    }

    /**
     * Names the posted fields and the theme blocks, which host templates and the website scripts rely on.
     */
    #[\Override]
    public function getBlockPrefix(): string
    {
        return 'hive_repeatable_group';
    }
}
