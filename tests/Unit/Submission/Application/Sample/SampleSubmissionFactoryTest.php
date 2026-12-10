<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Application\Sample;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\Model\WizardField;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Form\Domain\Model\WizardStep;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;
use Yiggle\Hive\Form\Domain\Receipt\WizardReceipt;
use Yiggle\Hive\Submission\Application\Sample\SampleSubmissionFactory;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmission;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionFactoryInterface;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;

final class SampleSubmissionFactoryTest extends TestCase
{
    public function testEveryFieldGetsAnExampleAnswer(): void
    {
        $form = new WizardForm('form');
        $step = new WizardStep('contact');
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
            $field = new WizardField($name . '-id');
            $field->setName($name);
            $field->setType($type);
            $field->setLabel($label);
            $field->setConfig($config);
            $step->addStepField(new WizardStepField($step, $field));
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
        $submissions = $this->createStub(WizardSubmissionFactoryInterface::class);
        $submissions->method('createNew')->willReturnCallback(static fn (): WizardSubmissionInterface => new WizardSubmission());
        $prices = $this->createStub(PriceCalculatorInterface::class);
        $prices->method('getReceipt')->willReturn(new WizardReceipt([], 1250));

        return new SampleSubmissionFactory($submissions, $prices, new IdentityTranslator(), new \Yiggle\Hive\Form\Application\FieldType\WizardFieldTypeRegistry(new \Symfony\Component\DependencyInjection\ServiceLocator([])));
    }
}
