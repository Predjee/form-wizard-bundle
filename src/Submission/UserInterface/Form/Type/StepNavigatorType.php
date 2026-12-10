<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Flow\FormFlowCursor;
use Symfony\Component\Form\Flow\FormFlowInterface;
use Symfony\Component\Form\Flow\Type\FinishFlowType;
use Symfony\Component\Form\Flow\Type\NextFlowType;
use Symfony\Component\Form\Flow\Type\PreviousFlowType;
use Symfony\Component\Form\Flow\Type\ResetFlowType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<mixed>
 *
 * @internal
 */
final class StepNavigatorType extends AbstractType
{
    #[\Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('reset', ResetFlowType::class, [
            'label' => $options['label_reset'],
            'include_if' => static fn (FormFlowCursor $cursor): bool => ! $cursor->isFirstStep(),
        ]);

        $builder->add('back', PreviousFlowType::class, [
            'validate' => false,
            'label' => $options['label_back'],
            'include_if' => $options['can_move_back'],
        ]);

        $builder->add('next', NextFlowType::class, [
            'label' => $options['label_next'],
            'include_if' => static fn (FormFlowCursor $cursor): bool => ! $options['is_last_step']($cursor),
        ]);

        $builder->add('finish', FinishFlowType::class, [
            'label' => $options['label_finish'],
            'include_if' => $options['is_last_step'],
            'attr' => [
                'data-turbo' => 'false',
            ],
        ]);
    }

    #[\Override]
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $root = $form->getRoot();
        $view->vars['label_finish'] = $options['label_finish'];
        $view->vars['finish_hint'] = $root instanceof FormFlowInterface ? ($options['finish_hint'])($root->getCursor()) : null;
    }

    #[\Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'mapped' => false,
            'priority' => -100,
            'translation_domain' => 'yiggle_hive',

            'label_reset' => 'yiggle_hive.submission.wizard.reset',
            'label_back' => 'yiggle_hive.submission.wizard.prev',
            'label_next' => 'yiggle_hive.submission.wizard.next',
            'label_finish' => 'yiggle_hive.submission.wizard.finish',
            'is_last_step' => static fn (FormFlowCursor $cursor): bool => $cursor->isLastStep(),
            'can_move_back' => static fn (FormFlowCursor $cursor): bool => ! $cursor->isFirstStep(),
            'finish_hint' => static fn (FormFlowCursor $cursor): ?string => null,
        ]);

        $resolver->setAllowedTypes('label_reset', 'string');
        $resolver->setAllowedTypes('label_back', 'string');
        $resolver->setAllowedTypes('label_next', 'string');
        $resolver->setAllowedTypes('label_finish', 'string');
        $resolver->setAllowedTypes('is_last_step', 'callable');
        $resolver->setAllowedTypes('can_move_back', 'callable');
        $resolver->setAllowedTypes('finish_hint', 'callable');
    }

    /**
     * Names the posted fields and the theme blocks, which host templates and the website scripts rely on.
     */
    #[\Override]
    public function getBlockPrefix(): string
    {
        return 'wizard_navigator';
    }
}
