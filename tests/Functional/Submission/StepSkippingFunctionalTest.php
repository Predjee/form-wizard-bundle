<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

use Symfony\Component\DomCrawler\Crawler;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\FormPaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionRule;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionSet;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

final class StepSkippingFunctionalTest extends FunctionalTestCase
{
    public function testHiddenStepIsSkippedForwardAndBackward(): void
    {
        $this->threeSteps(conditionalStep: 'second');

        $crawler = $this->next($this->client->request('GET', '/_wizard/skipping'));

        self::assertCount(1, $crawler->filter('input[name="wizard_flow[third][notes]"]'));
        self::assertCount(0, $crawler->filter('input[name="wizard_flow[second][extra]"]'));
        self::assertStringContainsString('2 / 2', $crawler->filter('.yw-progress-meta')->text());
        self::assertSame(['Done: First', 'Third'], $crawler->filter('.yw-stepper-label')->each(static fn (Crawler $label): string => trim($label->text())));

        $crawler = $this->client->submit($crawler->filter('button[name$="[back]"]')->form());

        self::assertCount(1, $crawler->filter('input[name="wizard_flow[first][gate]"]'));
    }

    public function testStepAppearsWhenItsConditionIsMet(): void
    {
        $this->threeSteps(conditionalStep: 'second');

        $crawler = $this->next($this->client->request('GET', '/_wizard/skipping'), [
            'wizard_flow[first][gate]' => '1',
        ]);

        self::assertCount(1, $crawler->filter('input[name="wizard_flow[second][extra]"]'));
        self::assertStringContainsString('2 / 3', $crawler->filter('.yw-progress-meta')->text());
    }

    public function testStepOverviewCarriesTheRulesOfLaterSteps(): void
    {
        $this->threeSteps(conditionalStep: 'second');

        $crawler = $this->client->request('GET', '/_wizard/skipping');

        self::assertCount(1, $crawler->filter('header[data-yw-stepper]'));
        self::assertStringContainsString('1 / 2', $crawler->filter('.yw-progress-meta')->text());

        $second = $crawler->filter('li[data-yw-step="second"]');
        self::assertCount(1, $second);
        self::assertNotNull($second->attr('hidden'));
        self::assertCount(1, $crawler->filter('.yw-progress-segment[data-yw-step="second"][hidden]'));

        /** @var array{rules: list<array{field: array{step: string, name: string}, operator: string}>} $conditions */
        $conditions = json_decode((string) $second->attr('data-yw-step-condition'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('first', $conditions['rules'][0]['field']['step']);
        self::assertSame('gate', $conditions['rules'][0]['field']['name']);
        self::assertSame('is_checked', $conditions['rules'][0]['operator']);

        self::assertNull($crawler->filter('li[data-yw-step="third"]')->attr('data-yw-step-condition'));
    }

    public function testFinishReplacesNextWhenRemainingStepsAreCertainlyHidden(): void
    {
        $this->threeSteps(conditionalStep: 'third');

        $crawler = $this->next($this->client->request('GET', '/_wizard/skipping'));

        self::assertCount(1, $crawler->filter('input[name="wizard_flow[second][extra]"]'));
        self::assertCount(1, $crawler->filter('button[name$="[finish]"]'));
        self::assertCount(0, $crawler->filter('button[name$="[next]"]'));
    }

    public function testNextFinishesWhenTheRemainingStepTurnsOutHidden(): void
    {
        $wizard = $this->wizard();
        $first = $this->step($wizard, 'first', 'First', 0);
        $this->field($first, 'gate', 'checkbox', 0);
        $second = $this->step($wizard, 'second', 'Second', 1);
        $second->setConditions($this->gateChecked());
        $this->field($second, 'extra', 'text', 0)->setRequired(true);
        $this->save($wizard);

        $crawler = $this->client->request('GET', '/_wizard/skipping');
        self::assertCount(1, $crawler->filter('button[name$="[next]"]'));
        self::assertCount(0, $crawler->filter('button[name$="[finish]"]'));

        $this->next($crawler);

        self::assertResponseRedirects();
        $submissions = $this->em->getRepository(WizardSubmission::class)->findAll();
        self::assertCount(1, $submissions);
        self::assertArrayNotHasKey('second', array_filter($submissions[0]->getData()));
    }

    public function testFinishIsNotOfferedWhileALaterStepCanStillAppear(): void
    {
        $this->threeSteps(conditionalStep: 'second');

        $crawler = $this->client->request('GET', '/_wizard/skipping');

        self::assertCount(0, $crawler->filter('button[name$="[finish]"]'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('optionalTypes')]
    public function testOptionalLastStepFinishesWhenLeftEmpty(string $type): void
    {
        $wizard = $this->wizard();
        $first = $this->step($wizard, 'first', 'First', 0);
        $this->field($first, 'gate', 'text', 0);
        $last = $this->step($wizard, 'last', 'Last', 1);
        $this->field($last, 'remark', $type, 0);
        $this->save($wizard);

        $crawler = $this->next($this->client->request('GET', '/_wizard/skipping'), [
            'wizard_flow[first][gate]' => 'x',
        ]);
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form());

        self::assertResponseRedirects();
        self::assertCount(1, $this->em->getRepository(WizardSubmission::class)->findAll());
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

        $crawler = $this->next($this->client->request('GET', '/_wizard/skipping'), [
            'wizard_flow[first][gate]' => '1',
        ]);
        $crawler = $this->next($crawler);
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form());

        self::assertResponseRedirects();
        self::assertCount(1, $this->em->getRepository(WizardSubmission::class)->findAll());
    }

    public function testHiddenConditionalLastStepFinishesFromFinishButton(): void
    {
        $this->threeSteps(conditionalStep: 'third');

        $crawler = $this->next($this->client->request('GET', '/_wizard/skipping'));
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form());

        self::assertResponseRedirects();
        self::assertCount(1, $this->em->getRepository(WizardSubmission::class)->findAll());
    }

    public function testNextCarriesFinishHintAndFinishesWhenTheDependentStepStaysHidden(): void
    {
        $this->remarkGatedSteps($this->wizard());

        $crawler = $this->client->request('GET', '/_wizard/skipping');
        $next = $crawler->filter('button[name$="[next]"]');
        self::assertCount(1, $next);
        self::assertNotEmpty($next->attr('data-yw-finish-hint'));

        $this->next($crawler, [
            'wizard_flow[first][remark]' => '',
        ]);

        self::assertResponseRedirects();
        self::assertCount(1, $this->em->getRepository(WizardSubmission::class)->findAll());
    }

    public function testFinishingThroughASkippedStepStillTakesTheFixedAmount(): void
    {
        $wizard = $this->wizard();
        $this->em->persist(new FormPaymentSettings($wizard, new PaymentSettings(paymentMode: PaymentMode::Required, paymentProvider: FakePaymentProvider::ALIAS, fixedAmount: '12.50')));
        $this->remarkGatedSteps($wizard);

        $this->next($this->client->request('GET', '/_wizard/skipping'), [
            'wizard_flow[first][remark]' => '',
        ]);

        $submissions = $this->em->getRepository(WizardSubmission::class)->findAll();
        self::assertCount(1, $submissions);
        self::assertSame(SubmissionStatus::AwaitingPayment, $submissions[0]->getStatus());
        self::assertStringContainsString('/_wizard/fake-payment/', (string) $this->client->getResponse()->headers->get('Location'));
    }

    private function remarkGatedSteps(WizardForm $wizard): void
    {
        $first = $this->step($wizard, 'first', 'First', 0);
        $this->field($first, 'remark', 'text', 0);
        $second = $this->step($wizard, 'second', 'Second', 1);
        $second->setConditions(new ConditionSet(rules: [new ConditionRule(new ConditionFieldReference('first', 'remark'), ConditionOperator::IsFilled)]));
        $this->field($second, 'extra', 'text', 0)->setRequired(true);
        $this->save($wizard);
    }

    private function threeSteps(string $conditionalStep): void
    {
        $wizard = $this->wizard();
        $first = $this->step($wizard, 'first', 'First', 0);
        $this->field($first, 'gate', 'checkbox', 0);
        $second = $this->step($wizard, 'second', 'Second', 1);
        $this->field($second, 'extra', 'text', 0);
        $third = $this->step($wizard, 'third', 'Third', 2);
        $this->field($third, 'notes', 'text', 0);

        ($conditionalStep === 'second' ? $second : $third)->setConditions($this->gateChecked());
        $this->save($wizard);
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

    private function wizard(): WizardForm
    {
        $this->client->disableReboot();
        $wizard = new WizardForm('skipping');
        $wizard->setTitle('Skipping');

        return $wizard;
    }

    private function step(WizardForm $wizard, string $uuid, string $title, int $position): WizardStep
    {
        $step = new WizardStep($uuid);
        $step->setTitle($title);
        $step->setPosition($position);
        $wizard->addStep($step);

        return $step;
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
}
