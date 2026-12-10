<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Domain\Condition;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Application\Condition\ConditionEvaluator;
use Yiggle\Hive\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\Hive\Form\Domain\Condition\ConditionOperator as Operator;
use Yiggle\Hive\Form\Domain\Condition\ConditionRule;
use Yiggle\Hive\Form\Domain\Condition\ConditionSet;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;

final class VisibilityMapTest extends TestCase
{
    public function testHiddenSourcesHideDependentChainsDespiteForgedAnswers(): void
    {
        $wizard = new Form('wizard');
        $step = $this->step($wizard, 'step', 0);
        $this->field($step, 'source', 0);
        $this->field($step, 'middle', 1)->showWhen($this->conditions('step', 'source', 'yes'));
        $this->field($step, 'last', 2)->showWhen($this->conditions('step', 'middle', 'forged'));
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
        $wizard = new Form('wizard');
        $first = $this->step($wizard, 'first', 0);
        $second = $this->step($wizard, 'second', 1);
        $this->field($first, 'source', 0)->getField()->relabel('Renamed label');
        $this->field($second, 'source', 0)->showWhen($this->conditions('first', 'source', 'yes'));
        $this->field($second, 'dependent', 1)->showWhen($this->conditions('second', 'source', 'other'));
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
        $wizard = new Form('wizard');
        $step = $this->step($wizard, 'step', 0);
        $this->field($step, 'missing-field', 0)->showWhen($this->conditions('step', 'deleted', 'yes'));
        $this->field($step, 'missing-step', 1)->showWhen($this->conditions('deleted', 'source', 'yes'));
        $this->field($step, 'cycle-a', 2)->showWhen($this->conditions('step', 'cycle-b', 'yes'));
        $this->field($step, 'cycle-b', 3)->showWhen($this->conditions('step', 'cycle-a', 'yes'));
        $this->field($step, 'self', 4)->showWhen($this->conditions('step', 'self', 'yes'));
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
        $wizard = new Form('wizard');
        $step = $this->step($wizard, 'step', 0);
        $this->field($step, 'source', 0);
        $this->field($step, 'dependent', 1)->showWhen(new ConditionSet(rules: [new ConditionRule(new ConditionFieldReference('step', 'source'), Operator::IsEmpty)]));
        self::assertTrue(new ConditionEvaluator()->visibleFields($wizard, [])->isVisible('step', 'dependent'));
    }

    public function testStepConditionsHideAllItsFieldsAndTheirDependents(): void
    {
        $wizard = new Form('wizard');
        $first = $this->step($wizard, 'first', 0);
        $this->field($first, 'source', 0);
        $second = $this->step($wizard, 'second', 1);
        $second->showWhen($this->conditions('first', 'source', 'yes'));
        $this->field($second, 'source', 0);
        $third = $this->step($wizard, 'third', 2);
        $this->field($third, 'dependent', 0)->showWhen($this->conditions('second', 'source', 'forged'));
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
        $wizard = new Form('wizard');
        $second = $this->step($wizard, 'second', 1);
        $dependent = $this->field($second, 'dependent', 1);
        $dependent->showWhen($this->conditions('second', 'source', 'yes'));
        $this->field($second, 'source', 0);
        $second->showWhen($this->conditions('first', 'source', 'yes'));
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
        self::assertSame([], new ConditionEvaluator()->visibleFields(new Form('empty'), [])->toArray());
    }

    private function step(Form $wizard, string $uuid, int $position): Step
    {
        $step = new Step($uuid);
        $step->placeAt($position);
        $wizard->addStep($step);

        return $step;
    }

    private function field(Step $step, string $name, int $position): StepField
    {
        $field = new Field($step->getUuid() . '-' . $name);
        $field->rename($name);
        $field->changeType('text');
        $stepField = new StepField($step, $field);
        $stepField->placeAt($position);
        $step->addStepField($stepField);

        return $stepField;
    }

    private function conditions(string $step, string $field, string $value): ConditionSet
    {
        return new ConditionSet(rules: [new ConditionRule(new ConditionFieldReference($step, $field), Operator::Is, $value)]);
    }
}
