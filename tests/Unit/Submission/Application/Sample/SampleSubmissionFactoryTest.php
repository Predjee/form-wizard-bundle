<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Application\Sample;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Form\Domain\Receipt\Receipt;
use Yiggle\Hive\Submission\Application\Sample\SampleSubmissionFactory;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionFactoryInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

final class SampleSubmissionFactoryTest extends TestCase
{
    public function testEveryFieldGetsAnExampleAnswer(): void
    {
        $form = new Form('form');
        $step = new Step('contact');
        $form->addStep($step);
        $fields = [
            'name' => ['text', [], 'Name'],
            'email' => ['email', [], 'Email'],
            'distance' => ['choice_with_price', [
                'options' => [[
                    'label' => '5 km',
                    'value' => '5',
                ], [
                    'label' => '10 km',
                    'value' => '10',
                ]],
            ], 'Distance'],
            'terms' => ['checkbox', [], 'Terms'],
            'walkers' => ['wizard_repeatable_group', [
                'rowFields' => [[
                    'name' => 'first_name',
                    'type' => 'text',
                    'label' => 'First name',
                ]],
            ], 'Walkers'],
        ];
        foreach ($fields as $name => [$type, $config, $label]) {
            $field = new Field($name . '-id');
            $field->setName($name);
            $field->setType($type);
            $field->setLabel($label);
            $field->setConfig($config);
            $step->addStepField(new StepField($step, $field));
        }

        $submission = $this->factory()->create($form, 'admin@example.test', 'https://example.test');

        self::assertSame([
            'contact' => [
                'name' => 'yiggle_hive.mail.test_mail.sample',
                'email' => 'admin@example.test',
                'distance' => '5',
                'terms' => true,
                'walkers' => [[
                    'first_name' => 'yiggle_hive.mail.test_mail.sample',
                ]],
            ],
        ], $submission->getData());
        self::assertSame('https://example.test/', $submission->getReturnUrl());
        self::assertSame(1250, $submission->getTotalAmountCents());
    }

    private function factory(): SampleSubmissionFactory
    {
        $submissions = $this->createStub(SubmissionFactoryInterface::class);
        $submissions->method('createNew')->willReturnCallback(static fn (): SubmissionInterface => new Submission());
        $prices = $this->createStub(PriceCalculatorInterface::class);
        $prices->method('getReceipt')->willReturn(new Receipt([], 1250));

        return new SampleSubmissionFactory($submissions, $prices, new IdentityTranslator(), new \Yiggle\Hive\Form\Application\FieldType\FieldTypeRegistry(new \Symfony\Component\DependencyInjection\ServiceLocator([])));
    }
}
