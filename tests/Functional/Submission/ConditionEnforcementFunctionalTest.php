<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\FormPaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionRule;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionSet;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Payment\TestPaymentProvider;

final class ConditionEnforcementFunctionalTest extends FunctionalTestCase
{
    public function testForgedHiddenPriceAndRequiredFieldsDoNotAffectReceiptOrPayment(): void
    {
        $wizard = $this->wizard();
        $step = new WizardStep('contact');
        $wizard->addStep($step);
        $this->field($step, 'gate', 'checkbox', 0);
        $this->conditionalFields($step, 'contact');
        $this->save($wizard);
        $crawler = $this->client->request('GET', '/_wizard/conditional');
        $form = $crawler->filter('button[name$="[finish]"]')->form();
        $post = [
            'contact' => [
                'paid' => '1',
                'details' => 'forged',
            ],
        ];
        $this->client->request('POST', '/_wizard/preview/conditional', [
            'wizard_flow' => $post,
        ]);
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Hidden extra', (string) $this->client->getResponse()->getContent());
        $values = $form->getPhpValues();
        $values['wizard_flow']['contact'] = $post['contact'];
        $this->client->request('POST', '/_wizard/conditional', $values);
        self::assertResponseRedirects('https://payments.example/checkout');
        $submission = $this->submission();
        self::assertSame(1000, $submission->getTotalAmountCents());
        self::assertArrayNotHasKey('paid', $submission->getData()['contact']);
        self::assertArrayNotHasKey('details', $submission->getData()['contact']);
        $provider = self::getContainer()->get(TestPaymentProvider::class);
        self::assertInstanceOf(TestPaymentProvider::class, $provider);
        self::assertSame([$submission->getUuid()], $provider->startedSubmissions);
        $calculator = self::getContainer()->get(PriceCalculatorInterface::class);
        self::assertInstanceOf(PriceCalculatorInterface::class, $calculator);
        self::assertSame(1000, $calculator->getReceipt($wizard, $post)->getTotalCents());
    }

    public function testVisibleRequiredFieldStillBlocksCompletion(): void
    {
        $wizard = $this->wizard();
        $step = new WizardStep('contact');
        $wizard->addStep($step);
        $this->field($step, 'gate', 'checkbox', 0);
        $this->conditionalFields($step, 'contact');
        $this->save($wizard);
        $crawler = $this->client->request('GET', '/_wizard/conditional');
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'wizard_flow[contact][gate]' => '1',
        ]));
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->em->getRepository(WizardSubmission::class)->count([]));
    }

    public function testFailedStepRendersAnErrorSummaryLinkedToItsFields(): void
    {
        $wizard = $this->wizard();
        $step = new WizardStep('contact');
        $wizard->addStep($step);
        $this->field($step, 'gate', 'checkbox', 0);
        $this->conditionalFields($step, 'contact');
        $this->save($wizard);
        $crawler = $this->client->request('GET', '/_wizard/conditional');
        self::assertCount(0, $crawler->filter('[data-yw-error-summary]'));
        self::assertSame('-1', $crawler->filter('[data-yw-step-heading]')->attr('tabindex'));

        $crawler = $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'wizard_flow[contact][gate]' => '1',
        ]));

        self::assertResponseStatusCodeSame(422);
        $summary = $crawler->filter('[data-yw-error-summary]');
        self::assertSame('-1', $summary->attr('tabindex'));
        $link = $summary->filter('a')->first();
        self::assertCount(1, $crawler->filter((string) $link->attr('href')));
    }

    public function testChangingEarlierAnswerRemovesSavedValuesFromLaterSteps(): void
    {
        $wizard = $this->wizard();
        $first = new WizardStep('first');
        $wizard->addStep($first);
        $this->field($first, 'gate', 'checkbox', 0);
        $second = new WizardStep('second');
        $second->setPosition(1);
        $wizard->addStep($second);
        $this->conditionalFields($second, 'first');
        $third = new WizardStep('third');
        $third->setPosition(2);
        $wizard->addStep($third);
        $this->field($third, 'notes', 'text', 0);
        $this->save($wizard);
        $crawler = $this->client->request('GET', '/_wizard/conditional');
        $crawler = $this->client->submit($crawler->filter('button[name$="[next]"]')->form([
            'wizard_flow[first][gate]' => '1',
        ]));
        self::assertResponseIsSuccessful();
        $crawler = $this->client->submit($crawler->filter('button[name$="[next]"]')->form([
            'wizard_flow[second][paid]' => '1',
            'wizard_flow[second][details]' => 'Previously visible',
        ]));
        self::assertResponseIsSuccessful();
        $crawler = $this->client->submit($crawler->filter('button[name$="[back]"]')->form());
        $crawler = $this->client->submit($crawler->filter('button[name$="[back]"]')->form());
        $form = $crawler->filter('button[name$="[next]"]')->form();
        $gate = $form['wizard_flow[first][gate]'];
        self::assertInstanceOf(\Symfony\Component\DomCrawler\Field\ChoiceFormField::class, $gate);
        $gate->untick();
        $crawler = $this->client->submit($form);
        $crawler = $this->client->submit($crawler->filter('button[name$="[next]"]')->form());
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form());
        self::assertResponseRedirects('https://payments.example/checkout');
        $submission = $this->submission();
        self::assertSame(1000, $submission->getTotalAmountCents());
        self::assertArrayNotHasKey('paid', $submission->getData()['second']);
        self::assertArrayNotHasKey('details', $submission->getData()['second']);
    }

    public function testConditionsUseTransformedSourceAnswersBeforeRequiredValidation(): void
    {
        $wizard = $this->wizard();
        $step = new WizardStep('contact');
        $wizard->addStep($step);
        $this->field($step, 'source', 'text', 0);
        $details = $this->field($step, 'details', 'text', 1);
        $details->setRequired(true);
        $details->setConditions(new ConditionSet(rules: [new ConditionRule(new ConditionFieldReference('contact', 'source'), ConditionOperator::Is, 'yes')]));
        $this->save($wizard);
        $crawler = $this->client->request('GET', '/_wizard/conditional');
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'wizard_flow[contact][source]' => ' yes ',
        ]));
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->em->getRepository(WizardSubmission::class)->count([]));
    }

    public function testHiddenFieldsAreRenderedHiddenWithTheirConditions(): void
    {
        $wizard = $this->wizard();
        $step = new WizardStep('contact');
        $wizard->addStep($step);
        $this->field($step, 'gate', 'checkbox', 0);
        $this->conditionalFields($step, 'contact');
        $this->save($wizard);

        $crawler = $this->client->request('GET', '/_wizard/conditional');

        $gate = $crawler->filter('[data-yw-condition-name="gate"]');
        self::assertNull($gate->attr('hidden'));
        self::assertNull($gate->attr('data-yw-condition'));
        self::assertSame('contact', $gate->attr('data-yw-condition-step'));

        $details = $crawler->filter('[data-yw-condition-name="details"]');
        self::assertNotNull($details->attr('hidden'));
        self::assertCount(1, $details->filter('input[name="wizard_flow[contact][details]"]'));
        self::assertSame([
            'match' => 'all',
            'rules' => [[
                'field' => [
                    'step' => 'contact',
                    'name' => 'gate',
                ],
                'operator' => 'is_checked',
                'value' => null,
            ]],
            'external' => [],
        ], json_decode((string) $details->attr('data-yw-condition'), true));
    }

    public function testHiddenFieldStaysRenderedAfterAValidationError(): void
    {
        $wizard = $this->wizard();
        $step = new WizardStep('contact');
        $wizard->addStep($step);
        $this->field($step, 'gate', 'checkbox', 0);
        $this->conditionalFields($step, 'contact');
        $this->field($step, 'email', 'text', 3)->setRequired(true);
        $this->save($wizard);

        $crawler = $this->client->request('GET', '/_wizard/conditional');
        $crawler = $this->client->submit($crawler->filter('button[name$="[finish]"]')->form());

        self::assertResponseStatusCodeSame(422);
        $details = $crawler->filter('[data-yw-condition-name="details"]');
        self::assertNotNull($details->attr('hidden'));
        self::assertCount(1, $details->filter('input[name="wizard_flow[contact][details]"]'));
        // The error container is always rendered for the JavaScript; a hidden field must not get a message in it.
        self::assertSame('', trim($details->filter('.yw-errors')->text('')));
    }

    public function testAnswersFromEarlierStepsAreEmbeddedForTheController(): void
    {
        $wizard = $this->wizard();
        $first = new WizardStep('first');
        $wizard->addStep($first);
        $this->field($first, 'gate', 'checkbox', 0);
        $second = new WizardStep('second');
        $second->setPosition(1);
        $wizard->addStep($second);
        $this->conditionalFields($second, 'first');
        $this->save($wizard);

        $crawler = $this->client->request('GET', '/_wizard/conditional');
        $crawler = $this->client->submit($crawler->filter('button[name$="[next]"]')->form([
            'wizard_flow[first][gate]' => '1',
        ]));

        $details = $crawler->filter('[data-yw-condition-name="details"]');
        self::assertNull($details->attr('hidden'));
        $conditions = json_decode((string) $details->attr('data-yw-condition'), true);
        self::assertIsArray($conditions);
        self::assertSame([
            'first' => [
                'gate' => true,
            ],
        ], $conditions['external']);
    }

    private function wizard(): WizardForm
    {
        $this->client->disableReboot();
        $wizard = new WizardForm('conditional');
        $wizard->setTitle('Registration');
        $this->em->persist(new FormPaymentSettings($wizard, new PaymentSettings(paymentMode: PaymentMode::Required, paymentProvider: 'test', fixedAmount: '10.00')));

        return $wizard;
    }

    private function conditionalFields(WizardStep $step, string $sourceStep): void
    {
        $conditions = new ConditionSet(rules: [new ConditionRule(new ConditionFieldReference($sourceStep, 'gate'), ConditionOperator::IsChecked)]);
        $price = $this->field($step, 'paid', 'checkbox_with_price', 1);
        $price->getField()->setConfig([
            'price' => '50.00',
            'receiptLabel' => 'Hidden extra',
        ]);
        $price->setBasePrice('7.00');
        $price->setRequired(true);
        $price->setConditions($conditions);
        $required = $this->field($step, 'details', 'text', 2);
        $required->setRequired(true);
        $required->setConditions($conditions);
    }

    private function field(WizardStep $step, string $name, string $type, int $position): WizardStepField
    {
        $field = new WizardField($step->getUuid() . '-' . $name);
        $field->setName($name);
        $field->setLabel($name);
        $field->setType($type);
        $link = new WizardStepField($step, $field);
        $link->setPosition($position);
        $step->addStepField($link);
        $this->em->persist($field);

        return $link;
    }

    private function save(WizardForm $wizard): void
    {
        $this->em->persist($wizard);
        $this->em->flush();
    }

    private function submission(): WizardSubmission
    {
        $submissions = $this->em->getRepository(WizardSubmission::class)->findAll();
        self::assertCount(1, $submissions);

        return $submissions[0];
    }
}
