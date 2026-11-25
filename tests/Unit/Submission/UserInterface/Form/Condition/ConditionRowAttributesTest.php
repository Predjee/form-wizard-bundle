<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\UserInterface\Form\Condition;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionRule;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionSet;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Submission\UserInterface\Form\Condition\ConditionRowAttributes;

final class ConditionRowAttributesTest extends TestCase
{
    public function testUnconditionalVisibleFieldOnlyCarriesItsReference(): void
    {
        self::assertSame([
            'data-yw-condition-step' => 'current',
            'data-yw-condition-name' => 'target',
        ], new ConditionRowAttributes()->build('current', $this->stepField(null), [], false));
    }

    public function testEmbedsOnlyReferencedVisibleAnswersFromOtherSteps(): void
    {
        $conditions = new ConditionSet('any', [
            $this->rule('earlier', 'date', ConditionOperator::IsFilled),
            $this->rule('earlier', 'rows', ConditionOperator::IsFilled),
            $this->rule('earlier', 'object', ConditionOperator::IsFilled),
            $this->rule('earlier', 'missing', ConditionOperator::IsFilled),
            $this->rule('current', 'local', ConditionOperator::IsFilled),
        ]);

        $attributes = new ConditionRowAttributes()->build('current', $this->stepField($conditions), [
            'earlier' => [
                'date' => new \DateTimeImmutable('2026-10-30 12:00'),
                'rows' => [
                    2 => [
                        'name' => 'Ann',
                    ],
                ],
                'object' => new \stdClass(),
                'unreferenced' => 'secret',
            ],
            'current' => [
                'local' => 'x',
            ],
        ], true);

        self::assertTrue($attributes['hidden']);
        $decoded = json_decode((string) $attributes['data-yw-condition'], true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame([
            'earlier' => [
                'date' => '2026-10-30',
                'rows' => [[
                    'unsupported' => true,
                ]],
                'object' => [
                    'unsupported' => true,
                ],
            ],
        ], $decoded['external']);
    }

    private function rule(string $step, string $name, ConditionOperator $operator): ConditionRule
    {
        return new ConditionRule(new ConditionFieldReference($step, $name), $operator);
    }

    private function stepField(?ConditionSet $conditions): WizardStepField
    {
        $field = new WizardField('target-field');
        $field->setName('target');
        $stepField = new WizardStepField(new WizardStep('current'), $field);
        $stepField->setConditions($conditions);

        return $stepField;
    }
}
