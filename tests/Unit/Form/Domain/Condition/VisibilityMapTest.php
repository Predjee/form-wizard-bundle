<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Domain\Condition;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionEvaluator;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator as Operator;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionRule;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionSet;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;

final class VisibilityMapTest extends TestCase
{
    public function testHiddenSourcesHideDependentChainsDespiteForgedAnswers(): void
    {
        $wizard = new WizardForm('wizard');
        $step = $this->step($wizard, 'step', 0);
        $this->field($step, 'source', 0);
        $this->field($step, 'middle', 1)->setConditions($this->conditions('step', 'source', 'yes'));
        $this->field($step, 'last', 2)->setConditions($this->conditions('step', 'middle', 'forged'));
        $map = new ConditionEvaluator()->visibleFields($wizard, [
            'step' => [
                'source' => 'no',
                'middle' => 'forged',
            ],
        ]);
        self::assertTrue($map->isVisible('step', 'source'));
        self::assertFalse($map->isVisible('step', 'middle'));
        self::assertFalse($map->isVisible('step', 'last'));
        self::assertFalse($map->isVisible('step', 'missing'));
        self::assertFalse($map->isVisible('missing', 'source'));
    }

    public function testVisibleChainsAcrossStepsAndFieldLabelsAreIndependent(): void
    {
        $wizard = new WizardForm('wizard');
        $first = $this->step($wizard, 'first', 0);
        $second = $this->step($wizard, 'second', 1);
        $this->field($first, 'source', 0)->getField()->setLabel('Renamed label');
        $this->field($second, 'source', 0)->setConditions($this->conditions('first', 'source', 'yes'));
        $this->field($second, 'dependent', 1)->setConditions($this->conditions('second', 'source', 'other'));
        $answers = [
            'first' => [
                'source' => 'yes',
            ],
            'second' => [
                'source' => 'other',
            ],
        ];
        $map = new ConditionEvaluator()->visibleFields($wizard, $answers);
        self::assertTrue($map->isVisible('second', 'source'));
        self::assertTrue($map->isVisible('second', 'dependent'));
        self::assertCount(2, $map->toArray());
    }

    public function testMissingSourceAndForwardReferencesAndCyclesRemainHidden(): void
    {
        $wizard = new WizardForm('wizard');
        $step = $this->step($wizard, 'step', 0);
        $this->field($step, 'missing-field', 0)->setConditions($this->conditions('step', 'deleted', 'yes'));
        $this->field($step, 'missing-step', 1)->setConditions($this->conditions('deleted', 'source', 'yes'));
        $this->field($step, 'cycle-a', 2)->setConditions($this->conditions('step', 'cycle-b', 'yes'));
        $this->field($step, 'cycle-b', 3)->setConditions($this->conditions('step', 'cycle-a', 'yes'));
        $this->field($step, 'self', 4)->setConditions($this->conditions('step', 'self', 'yes'));
        $map = new ConditionEvaluator()->visibleFields($wizard, [
            'step' => [
                'deleted' => 'yes',
                'cycle-a' => 'yes',
                'cycle-b' => 'yes',
                'self' => 'yes',
            ],
            'deleted' => [
                'source' => 'yes',
            ],
        ]);
        foreach (['missing-field', 'missing-step', 'cycle-a', 'cycle-b', 'self'] as $name) {
            self::assertFalse($map->isVisible('step', $name));
        }
    }

    public function testUnansweredExistingSourceCanSatisfyEmptyRule(): void
    {
        $wizard = new WizardForm('wizard');
        $step = $this->step($wizard, 'step', 0);
        $this->field($step, 'source', 0);
        $this->field($step, 'dependent', 1)->setConditions(new ConditionSet(rules: [new ConditionRule(new ConditionFieldReference('step', 'source'), Operator::IsEmpty)]));
        self::assertTrue(new ConditionEvaluator()->visibleFields($wizard, [])->isVisible('step', 'dependent'));
    }

    public function testStepConditionsHideAllItsFieldsAndTheirDependents(): void
    {
        $wizard = new WizardForm('wizard');
        $first = $this->step($wizard, 'first', 0);
        $this->field($first, 'source', 0);
        $second = $this->step($wizard, 'second', 1);
        $second->setConditions($this->conditions('first', 'source', 'yes'));
        $this->field($second, 'source', 0);
        $third = $this->step($wizard, 'third', 2);
        $this->field($third, 'dependent', 0)->setConditions($this->conditions('second', 'source', 'forged'));
        $map = new ConditionEvaluator()->visibleFields($wizard, [
            'first' => [
                'source' => 'no',
            ],
            'second' => [
                'source' => 'forged',
            ],
        ]);
        self::assertFalse($map->isVisible('second', 'source'));
        self::assertFalse($map->isVisible('third', 'dependent'));
    }

    public function testPositionsDetermineEvaluationOrderAndAbsentConditionsAreUnconditional(): void
    {
        $wizard = new WizardForm('wizard');
        $second = $this->step($wizard, 'second', 1);
        $dependent = $this->field($second, 'dependent', 1);
        $dependent->setConditions($this->conditions('second', 'source', 'yes'));
        $this->field($second, 'source', 0);
        $second->setConditions($this->conditions('first', 'source', 'yes'));
        $first = $this->step($wizard, 'first', 0);
        $this->field($first, 'source', 0);
        $map = new ConditionEvaluator()->visibleFields($wizard, [
            'first' => [
                'source' => 'yes',
            ],
            'second' => [
                'source' => 'yes',
            ],
        ]);
        self::assertTrue($map->isVisible('second', 'dependent'));
        self::assertTrue(new ConditionEvaluator()->visibleFields($wizard, [])->isVisible('first', 'source'));
        self::assertSame([], new ConditionEvaluator()->visibleFields(new WizardForm('empty'), [])->toArray());
    }

    private function step(WizardForm $wizard, string $uuid, int $position): WizardStep
    {
        $step = new WizardStep($uuid);
        $step->setPosition($position);
        $wizard->addStep($step);

        return $step;
    }

    private function field(WizardStep $step, string $name, int $position): WizardStepField
    {
        $field = new WizardField($step->getUuid() . '-' . $name);
        $field->setName($name);
        $field->setType('text');
        $stepField = new WizardStepField($step, $field);
        $stepField->setPosition($position);
        $step->addStepField($stepField);

        return $stepField;
    }

    private function conditions(string $step, string $field, string $value): ConditionSet
    {
        return new ConditionSet(rules: [new ConditionRule(new ConditionFieldReference($step, $field), Operator::Is, $value)]);
    }
}
