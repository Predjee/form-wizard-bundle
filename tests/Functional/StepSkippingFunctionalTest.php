<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional;

use Symfony\Component\DomCrawler\Crawler;
use Yiggle\FormWizardBundle\Domain\Entity\WizardField;
use Yiggle\FormWizardBundle\Domain\Entity\WizardForm;
use Yiggle\FormWizardBundle\Domain\Entity\WizardStep;
use Yiggle\FormWizardBundle\Domain\Entity\WizardStepField;
use Yiggle\FormWizardBundle\Domain\Entity\WizardSubmission;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionFieldReference;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionRule;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionSet;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentMode;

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
        $wizard->setPaymentSettings($wizard->getPaymentSettings()->withPaymentMode(PaymentMode::None));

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
