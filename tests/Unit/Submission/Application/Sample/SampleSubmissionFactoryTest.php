<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\Application\Sample;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceipt;
use Yiggle\FormWizardBundle\Submission\Application\Sample\SampleSubmissionFactory;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionFactoryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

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
                'name' => 'yiggle_form_wizard.mail.test_mail.sample',
                'email' => 'admin@example.test',
                'distance' => '5',
                'terms' => true,
                'walkers' => [[
                    'first_name' => 'yiggle_form_wizard.mail.test_mail.sample',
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

        return new SampleSubmissionFactory($submissions, $prices, new IdentityTranslator());
    }
}
