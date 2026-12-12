<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\Hive\Form\Domain\Condition\ConditionOperator;
use Yiggle\Hive\Form\Domain\Condition\ConditionRule;
use Yiggle\Hive\Form\Domain\Condition\ConditionSet;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Kernel\Payment\TestPaymentProvider;

final class ConditionEnforcementFunctionalTest extends FunctionalTestCase
{
    public function testForgedHiddenPriceAndRequiredFieldsDoNotAffectReceiptOrPayment(): void
    {
        $hiveForm = $this->hiveForm();
        $step = new Step('contact');
        $hiveForm->addStep($step);
        $this->field($step, 'gate', 'checkbox', 0);
        $this->conditionalFields($step, 'contact');
        $this->save($hiveForm);
        $crawler = $this->client->request('GET', '/_hive/form/conditional');
        $form = $crawler->filter('button[name$="[finish]"]')->form();
        $post = [
            'contact' => [
                'paid' => '1',
                'details' => 'forged',
            ],
        ];
        $this->client->request('POST', '/_hive/receipt-preview/conditional', [
            'hive_flow' => $post,
        ]);
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Hidden extra', (string) $this->client->getResponse()->getContent());
        $values = $form->getPhpValues();
        $values['hive_flow']['contact'] = $post['contact'];
        $this->client->request('POST', '/_hive/form/conditional', $values);
        self::assertResponseRedirects('https://payments.example/checkout');
        $submission = $this->submission();
        self::assertSame(1000, $submission->getTotalAmountMinor());
        self::assertArrayNotHasKey('paid', $submission->getData()['contact']);
        self::assertArrayNotHasKey('details', $submission->getData()['contact']);
        $provider = self::getContainer()->get(TestPaymentProvider::class);
        self::assertInstanceOf(TestPaymentProvider::class, $provider);
        self::assertSame([$submission->getUuid()], $provider->startedSubmissions);
        $calculator = self::getContainer()->get(PriceCalculatorInterface::class);
        self::assertInstanceOf(PriceCalculatorInterface::class, $calculator);
        self::assertSame(1000, $calculator->getReceipt($hiveForm, $post)->getTotalMinor());
    }

    public function testVisibleRequiredFieldStillBlocksCompletion(): void
    {
        $hiveForm = $this->hiveForm();
        $step = new Step('contact');
        $hiveForm->addStep($step);
        $this->field($step, 'gate', 'checkbox', 0);
        $this->conditionalFields($step, 'contact');
        $this->save($hiveForm);
        $crawler = $this->client->request('GET', '/_hive/form/conditional');
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'hive_flow[contact][gate]' => '1',
        ]));
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->em->getRepository(Submission::class)->count([]));
    }

    public function testFailedStepRendersAnErrorSummaryLinkedToItsFields(): void
    {
        $hiveForm = $this->hiveForm();
        $step = new Step('contact');
        $hiveForm->addStep($step);
        $this->field($step, 'gate', 'checkbox', 0);
        $this->conditionalFields($step, 'contact');
        $this->save($hiveForm);
        $crawler = $this->client->request('GET', '/_hive/form/conditional');
        self::assertCount(0, $crawler->filter('[data-hive-error-summary]'));
        self::assertSame('-1', $crawler->filter('[data-hive-step-heading]')->attr('tabindex'));

        $crawler = $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'hive_flow[contact][gate]' => '1',
        ]));

        self::assertResponseStatusCodeSame(422);
        $summary = $crawler->filter('[data-hive-error-summary]');
        self::assertSame('-1', $summary->attr('tabindex'));
        $link = $summary->filter('a')->first();
        self::assertCount(1, $crawler->filter((string) $link->attr('href')));
    }

    public function testChangingEarlierAnswerRemovesSavedValuesFromLaterSteps(): void
    {
        $hiveForm = $this->hiveForm();
        $first = new Step('first');
        $hiveForm->addStep($first);
        $this->field($first, 'gate', 'checkbox', 0);
        $second = new Step('second');
        $second->placeAt(1);
        $hiveForm->addStep($second);
        $this->conditionalFields($second, 'first');
        $third = new Step('third');
        $third->placeAt(2);
        $hiveForm->addStep($third);
        $this->field($third, 'notes', 'text', 0);
        $this->save($hiveForm);
        $crawler = $this->client->request('GET', '/_hive/form/conditional');
        $crawler = $this->client->submit($crawler->filter('button[name$="[next]"]')->form([
            'hive_flow[first][gate]' => '1',
        ]));
        self::assertResponseIsSuccessful();
        $crawler = $this->client->submit($crawler->filter('button[name$="[next]"]')->form([
            'hive_flow[second][paid]' => '1',
            'hive_flow[second][details]' => 'Previously visible',
        ]));
        self::assertResponseIsSuccessful();
        $crawler = $this->client->submit($crawler->filter('button[name$="[back]"]')->form());
        $crawler = $this->client->submit($crawler->filter('button[name$="[back]"]')->form());
        $form = $crawler->filter('button[name$="[next]"]')->form();
        $gate = $form['hive_flow[first][gate]'];
        self::assertInstanceOf(\Symfony\Component\DomCrawler\Field\ChoiceFormField::class, $gate);
        $gate->untick();
        $crawler = $this->client->submit($form);
        $crawler = $this->client->submit($crawler->filter('button[name$="[next]"]')->form());
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form());
        self::assertResponseRedirects('https://payments.example/checkout');
        $submission = $this->submission();
        self::assertSame(1000, $submission->getTotalAmountMinor());
        self::assertArrayNotHasKey('paid', $submission->getData()['second']);
        self::assertArrayNotHasKey('details', $submission->getData()['second']);
    }

    public function testConditionsUseTransformedSourceAnswersBeforeRequiredValidation(): void
    {
        $hiveForm = $this->hiveForm();
        $step = new Step('contact');
        $hiveForm->addStep($step);
        $this->field($step, 'source', 'text', 0);
        $details = $this->field($step, 'details', 'text', 1);
        $details->makeRequired(true);
        $details->showWhen(new ConditionSet(rules: [new ConditionRule(new ConditionFieldReference('contact', 'source'), ConditionOperator::Is, 'yes')]));
        $this->save($hiveForm);
        $crawler = $this->client->request('GET', '/_hive/form/conditional');
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'hive_flow[contact][source]' => ' yes ',
        ]));
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->em->getRepository(Submission::class)->count([]));
    }

    public function testHiddenFieldsAreRenderedHiddenWithTheirConditions(): void
    {
        $hiveForm = $this->hiveForm();
        $step = new Step('contact');
        $hiveForm->addStep($step);
        $this->field($step, 'gate', 'checkbox', 0);
        $this->conditionalFields($step, 'contact');
        $this->save($hiveForm);

        $crawler = $this->client->request('GET', '/_hive/form/conditional');

        $gate = $crawler->filter('[data-hive-condition-name="gate"]');
        self::assertNull($gate->attr('hidden'));
        self::assertNull($gate->attr('data-hive-condition'));
        self::assertSame('contact', $gate->attr('data-hive-condition-step'));

        $details = $crawler->filter('[data-hive-condition-name="details"]');
        self::assertNotNull($details->attr('hidden'));
        self::assertCount(1, $details->filter('input[name="hive_flow[contact][details]"]'));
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
        ], json_decode((string) $details->attr('data-hive-condition'), true));
    }

    public function testHiddenFieldStaysRenderedAfterAValidationError(): void
    {
        $hiveForm = $this->hiveForm();
        $step = new Step('contact');
        $hiveForm->addStep($step);
        $this->field($step, 'gate', 'checkbox', 0);
        $this->conditionalFields($step, 'contact');
        $this->field($step, 'email', 'text', 3)->makeRequired(true);
        $this->save($hiveForm);

        $crawler = $this->client->request('GET', '/_hive/form/conditional');
        $crawler = $this->client->submit($crawler->filter('button[name$="[finish]"]')->form());

        self::assertResponseStatusCodeSame(422);
        $details = $crawler->filter('[data-hive-condition-name="details"]');
        self::assertNotNull($details->attr('hidden'));
        self::assertCount(1, $details->filter('input[name="hive_flow[contact][details]"]'));
        // The error container is always rendered for the JavaScript; a hidden field must not get a message in it.
        self::assertSame('', trim($details->filter('.hive-errors')->text('')));
    }

    public function testAnswersFromEarlierStepsAreEmbeddedForTheController(): void
    {
        $hiveForm = $this->hiveForm();
        $first = new Step('first');
        $hiveForm->addStep($first);
        $this->field($first, 'gate', 'checkbox', 0);
        $second = new Step('second');
        $second->placeAt(1);
        $hiveForm->addStep($second);
        $this->conditionalFields($second, 'first');
        $this->save($hiveForm);

        $crawler = $this->client->request('GET', '/_hive/form/conditional');
        $crawler = $this->client->submit($crawler->filter('button[name$="[next]"]')->form([
            'hive_flow[first][gate]' => '1',
        ]));

        $details = $crawler->filter('[data-hive-condition-name="details"]');
        self::assertNull($details->attr('hidden'));
        $conditions = json_decode((string) $details->attr('data-hive-condition'), true);
        self::assertIsArray($conditions);
        self::assertSame([
            'first' => [
                'gate' => true,
            ],
        ], $conditions['external']);
    }

    private function hiveForm(): Form
    {
        $this->client->disableReboot();
        $hiveForm = new Form('conditional');
        $hiveForm->rename('Registration');
        $this->em->persist(new FormPaymentSettings($hiveForm, new PaymentSettings(paymentMode: PaymentMode::Online, paymentProvider: 'test', fixedAmount: '10.00')));

        return $hiveForm;
    }

    private function conditionalFields(Step $step, string $sourceStep): void
    {
        $conditions = new ConditionSet(rules: [new ConditionRule(new ConditionFieldReference($sourceStep, 'gate'), ConditionOperator::IsChecked)]);
        $price = $this->field($step, 'paid', 'checkbox_with_price', 1);
        $price->getField()->configure([
            'price' => '50.00',
            'receiptLabel' => 'Hidden extra',
        ]);
        $price->chargeBasePrice('7.00');
        $price->makeRequired(true);
        $price->showWhen($conditions);
        $required = $this->field($step, 'details', 'text', 2);
        $required->makeRequired(true);
        $required->showWhen($conditions);
    }

    private function field(Step $step, string $name, string $type, int $position): StepField
    {
        $field = new Field($step->getUuid() . '-' . $name);
        $field->rename($name);
        $field->relabel($name);
        $field->changeType($type);
        $link = new StepField($step, $field);
        $link->placeAt($position);
        $step->addStepField($link);
        $this->em->persist($field);

        return $link;
    }

    private function save(Form $hiveForm): void
    {
        $this->em->persist($hiveForm);
        $this->em->flush();
    }

    private function submission(): Submission
    {
        $submissions = $this->em->getRepository(Submission::class)->findAll();
        self::assertCount(1, $submissions);

        return $submissions[0];
    }
}
