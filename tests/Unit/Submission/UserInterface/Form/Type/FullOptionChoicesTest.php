<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\UserInterface\Form\Type;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Validation;
use Yiggle\Hive\Submission\UserInterface\Form\Type\FullOptionChoices;

final class FullOptionChoicesTest extends TestCase
{
    public function testAFullOptionIsLabelledDisabledAndRefused(): void
    {
        $choices = new FullOptionChoices();
        $options = $choices->labelAndRefuse([
            'choices' => [
                'Pottery' => 'pottery',
                'Painting' => 'painting',
            ],
            'choice_attr' => [
                'Painting' => [
                    'data-extra' => 'kept',
                ],
            ],
        ], ['pottery']);
        $options = $choices->disable($options, ['pottery']);

        $form = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->getFormFactory()
            ->create(ChoiceType::class, null, $options);
        $view = $form->createView();

        self::assertSame(['Pottery – Full', 'Painting'], array_map(static fn ($choice): string => $choice->label, array_values($view->vars['choices'])));
        self::assertSame([
            'disabled' => 'disabled',
        ], array_values($view->vars['choices'])[0]->attr);
        self::assertSame([
            'data-extra' => 'kept',
        ], array_values($view->vars['choices'])[1]->attr);

        $form->submit('pottery');
        self::assertFalse($form->isValid());
        self::assertSame('This option is full.', $form->getErrors()[0]->getMessage());
    }

    public function testWithoutFullOptionsNothingChanges(): void
    {
        $options = [
            'choices' => [
                'Pottery' => 'pottery',
            ],
        ];
        $choices = new FullOptionChoices();

        self::assertSame($options, $choices->disable($choices->labelAndRefuse($options, []), []));
    }
}
