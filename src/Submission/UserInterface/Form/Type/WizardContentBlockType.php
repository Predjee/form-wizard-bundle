<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Shows editor text and an optional image between the fields; it is not mapped, so it never adds data.
 *
 * @extends AbstractType<null>
 *
 * @internal
 */
final class WizardContentBlockType extends AbstractType
{
    #[\Override]
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['content'] = $options['content'];
        $view->vars['image_url'] = $options['image_url'];
        $view->vars['image_alt'] = $options['image_alt'];
        $view->vars['show_label'] = $options['show_label'];
    }

    #[\Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'compound' => false,
            'mapped' => false,
            'required' => false,
            'content' => null,
            'image_url' => null,
            'image_alt' => '',
            'show_label' => false,
        ]);
        $resolver->setNormalizer('mapped', static fn (): bool => false);
        $resolver->setNormalizer('required', static fn (): bool => false);
        $resolver->setNormalizer('constraints', static fn (): array => []);
    }

    #[\Override]
    public function getBlockPrefix(): string
    {
        return 'wizard_content_block';
    }
}
