<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Symfony\Component\DomCrawler\Crawler;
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
use Yiggle\Hive\Payment\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

final class StepSkippingFunctionalTest extends FunctionalTestCase
{
    public function testHiddenStepIsSkippedForwardAndBackward(): void
    {
        $this->threeSteps(conditionalStep: 'second');

        $crawler = $this->next($this->client->request('GET', '/_hive/form/skipping'));

        self::assertCount(1, $crawler->filter('input[name="hive_flow[third][notes]"]'));
        self::assertCount(0, $crawler->filter('input[name="hive_flow[second][extra]"]'));
        self::assertStringContainsString('2 / 2', $crawler->filter('.hive-progress-meta')->text());
        self::assertSame(['Done: First', 'Third'], $crawler->filter('.hive-stepper-label')->each(static fn (Crawler $label): string => trim($label->text())));

        $crawler = $this->client->submit($crawler->filter('button[name$="[back]"]')->form());

        self::assertCount(1, $crawler->filter('input[name="hive_flow[first][gate]"]'));
    }

    public function testStepAppearsWhenItsConditionIsMet(): void
    {
        $this->threeSteps(conditionalStep: 'second');

        $crawler = $this->next($this->client->request('GET', '/_hive/form/skipping'), [
            'hive_flow[first][gate]' => '1',
        ]);

        self::assertCount(1, $crawler->filter('input[name="hive_flow[second][extra]"]'));
        self::assertStringContainsString('2 / 3', $crawler->filter('.hive-progress-meta')->text());
    }

    public function testStepOverviewCarriesTheRulesOfLaterSteps(): void
    {
        $this->threeSteps(conditionalStep: 'second');

        $crawler = $this->client->request('GET', '/_hive/form/skipping');

        self::assertCount(1, $crawler->filter('header[data-hive-stepper]'));
        self::assertStringContainsString('1 / 2', $crawler->filter('.hive-progress-meta')->text());

        $second = $crawler->filter('li[data-hive-step="second"]');
        self::assertCount(1, $second);
        self::assertNotNull($second->attr('hidden'));
        self::assertCount(1, $crawler->filter('.hive-progress-segment[data-hive-step="second"][hidden]'));

        /** @var array{rules: list<array{field: array{step: string, name: string}, operator: string}>} $conditions */
        $conditions = json_decode((string) $second->attr('data-hive-step-condition'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('first', $conditions['rules'][0]['field']['step']);
        self::assertSame('gate', $conditions['rules'][0]['field']['name']);
        self::assertSame('is_checked', $conditions['rules'][0]['operator']);

        self::assertNull($crawler->filter('li[data-hive-step="third"]')->attr('data-hive-step-condition'));
    }

    public function testFinishReplacesNextWhenRemainingStepsAreCertainlyHidden(): void
    {
        $this->threeSteps(conditionalStep: 'third');

        $crawler = $this->next($this->client->request('GET', '/_hive/form/skipping'));

        self::assertCount(1, $crawler->filter('input[name="hive_flow[second][extra]"]'));
        self::assertCount(1, $crawler->filter('button[name$="[finish]"]'));
        self::assertCount(0, $crawler->filter('button[name$="[next]"]'));
    }

    public function testNextFinishesWhenTheRemainingStepTurnsOutHidden(): void
    {
        $hiveForm = $this->hiveForm();
        $first = $this->step($hiveForm, 'first', 'First', 0);
        $this->field($first, 'gate', 'checkbox', 0);
        $second = $this->step($hiveForm, 'second', 'Second', 1);
        $second->showWhen($this->gateChecked());
        $this->field($second, 'extra', 'text', 0)->makeRequired(true);
        $this->save($hiveForm);

        $crawler = $this->client->request('GET', '/_hive/form/skipping');
        self::assertCount(1, $crawler->filter('button[name$="[next]"]'));
        self::assertCount(0, $crawler->filter('button[name$="[finish]"]'));

        $this->next($crawler);

        self::assertResponseRedirects();
        $submissions = $this->em->getRepository(Submission::class)->findAll();
        self::assertCount(1, $submissions);
        self::assertArrayNotHasKey('second', array_filter($submissions[0]->getData()));
    }

    public function testFinishIsNotOfferedWhileALaterStepCanStillAppear(): void
    {
        $this->threeSteps(conditionalStep: 'second');

        $crawler = $this->client->request('GET', '/_hive/form/skipping');

        self::assertCount(0, $crawler->filter('button[name$="[finish]"]'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('optionalTypes')]
    public function testOptionalLastStepFinishesWhenLeftEmpty(string $type): void
    {
        $hiveForm = $this->hiveForm();
        $first = $this->step($hiveForm, 'first', 'First', 0);
        $this->field($first, 'gate', 'text', 0);
        $last = $this->step($hiveForm, 'last', 'Last', 1);
        $this->field($last, 'remark', $type, 0);
        $this->save($hiveForm);

        $crawler = $this->next($this->client->request('GET', '/_hive/form/skipping'), [
            'hive_flow[first][gate]' => 'x',
        ]);
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form());

        self::assertResponseRedirects();
        self::assertCount(1, $this->em->getRepository(Submission::class)->findAll());
    }

    /**
     * @return iterable<array{string}>
     */
    public static function optionalTypes(): iterable
    {
        yield ['text'];
        yield ['checkbox'];
        yield ['textarea'];
    }

    public function testVisibleConditionalLastStepFinishes(): void
    {
        $this->threeSteps(conditionalStep: 'third');

        $crawler = $this->next($this->client->request('GET', '/_hive/form/skipping'), [
            'hive_flow[first][gate]' => '1',
        ]);
        $crawler = $this->next($crawler);
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form());

        self::assertResponseRedirects();
        self::assertCount(1, $this->em->getRepository(Submission::class)->findAll());
    }

    public function testHiddenConditionalLastStepFinishesFromFinishButton(): void
    {
        $this->threeSteps(conditionalStep: 'third');

        $crawler = $this->next($this->client->request('GET', '/_hive/form/skipping'));
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form());

        self::assertResponseRedirects();
        self::assertCount(1, $this->em->getRepository(Submission::class)->findAll());
    }

    public function testNextCarriesFinishHintAndFinishesWhenTheDependentStepStaysHidden(): void
    {
        $this->remarkGatedSteps($this->hiveForm());

        $crawler = $this->client->request('GET', '/_hive/form/skipping');
        $next = $crawler->filter('button[name$="[next]"]');
        self::assertCount(1, $next);
        self::assertNotEmpty($next->attr('data-hive-finish-hint'));

        $this->next($crawler, [
            'hive_flow[first][remark]' => '',
        ]);

        self::assertResponseRedirects();
        self::assertCount(1, $this->em->getRepository(Submission::class)->findAll());
    }

    public function testFinishingThroughASkippedStepStillTakesTheFixedAmount(): void
    {
        $hiveForm = $this->hiveForm();
        $this->em->persist(new FormPaymentSettings($hiveForm, new PaymentSettings(paymentMode: PaymentMode::Online, paymentProvider: FakePaymentProvider::ALIAS, fixedAmount: '12.50')));
        $this->remarkGatedSteps($hiveForm);

        $this->next($this->client->request('GET', '/_hive/form/skipping'), [
            'hive_flow[first][remark]' => '',
        ]);

        $submissions = $this->em->getRepository(Submission::class)->findAll();
        self::assertCount(1, $submissions);
        self::assertSame(SubmissionStatus::AwaitingPayment, $submissions[0]->getStatus());
        self::assertStringContainsString('/_hive/fake-payment/', (string) $this->client->getResponse()->headers->get('Location'));
    }

    private function remarkGatedSteps(Form $hiveForm): void
    {
        $first = $this->step($hiveForm, 'first', 'First', 0);
        $this->field($first, 'remark', 'text', 0);
        $second = $this->step($hiveForm, 'second', 'Second', 1);
        $second->showWhen(new ConditionSet(rules: [new ConditionRule(new ConditionFieldReference('first', 'remark'), ConditionOperator::IsFilled)]));
        $this->field($second, 'extra', 'text', 0)->makeRequired(true);
        $this->save($hiveForm);
    }

    private function threeSteps(string $conditionalStep): void
    {
        $hiveForm = $this->hiveForm();
        $first = $this->step($hiveForm, 'first', 'First', 0);
        $this->field($first, 'gate', 'checkbox', 0);
        $second = $this->step($hiveForm, 'second', 'Second', 1);
        $this->field($second, 'extra', 'text', 0);
        $third = $this->step($hiveForm, 'third', 'Third', 2);
        $this->field($third, 'notes', 'text', 0);

        ($conditionalStep === 'second' ? $second : $third)->showWhen($this->gateChecked());
        $this->save($hiveForm);
    }

    /**
     * @param array<string, string> $values
     */
    private function next(Crawler $crawler, array $values = []): Crawler
    {
        return $this->client->submit($crawler->filter('button[name$="[next]"]')->form($values));
    }

    private function gateChecked(): ConditionSet
    {
        return new ConditionSet(rules: [new ConditionRule(new ConditionFieldReference('first', 'gate'), ConditionOperator::IsChecked)]);
    }

    private function hiveForm(): Form
    {
        $this->client->disableReboot();
        $hiveForm = new Form('skipping');
        $hiveForm->rename('Skipping');

        return $hiveForm;
    }

    private function step(Form $hiveForm, string $uuid, string $title, int $position): Step
    {
        $step = new Step($uuid);
        $step->retitle($title);
        $step->placeAt($position);
        $hiveForm->addStep($step);

        return $step;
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
}
