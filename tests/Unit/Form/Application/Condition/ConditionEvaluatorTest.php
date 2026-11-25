<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Application\Condition;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionEvaluator;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator as Operator;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionRule;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionSet;

final class ConditionEvaluatorTest extends TestCase
{
    #[DataProvider('operatorCases')]
    public function testOperators(Operator $operator, mixed $answer, mixed $value, bool $expected): void
    {
        $conditions = new ConditionSet(rules: [new ConditionRule(new ConditionFieldReference('step', 'source'), $operator, $value)]);
        self::assertSame($expected, new ConditionEvaluator()->isSatisfied($conditions, [
            'step' => [
                'source' => $answer,
            ],
        ]));
    }

    /**
     * @return iterable<string, array{Operator, mixed, mixed, bool}>
     */
    public static function operatorCases(): iterable
    {
        yield 'is equal' => [Operator::Is, 'yes', 'yes', true];
        yield 'contains ignores case' => [Operator::Contains, 'Basisschool De Zon', 'zon', true];
        yield 'contains trims the value' => [Operator::Contains, 'Klazienaveen', ' veen ', true];
        yield 'contains misses' => [Operator::Contains, 'Klazienaveen', 'emmen', false];
        yield 'contains on non-text' => [Operator::Contains, ['zon'], 'zon', false];
        yield 'is different' => [Operator::Is, 'no', 'yes', false];
        yield 'is not equal' => [Operator::IsNot, 'no', 'yes', true];
        yield 'is not same' => [Operator::IsNot, 'yes', 'yes', false];
        yield 'is contains' => [Operator::Is, ['a', 'b'], 'b', true];
        yield 'is not excludes' => [Operator::IsNot, ['a', 'b'], 'b', false];
        yield 'is not absent option' => [Operator::IsNot, ['a'], 'b', true];
        yield 'choice integer string' => [Operator::Is, '1', 1, true];
        yield 'leading zero matters' => [Operator::Is, '01', 1, false];
        yield 'no loose boolean equality' => [Operator::Is, 'anything', true, false];
        yield 'boolean equality' => [Operator::Is, false, false, true];
        yield 'one of scalar' => [Operator::IsOneOf, 'b', ['a', 'b'], true];
        yield 'one of scalar absent' => [Operator::IsOneOf, 'c', ['a', 'b'], false];
        yield 'one of list overlap' => [Operator::IsOneOf, ['b', 'c'], ['a', 'b'], true];
        yield 'one of list no overlap' => [Operator::IsOneOf, ['c'], ['a', 'b'], false];
        yield 'none of scalar' => [Operator::IsNoneOf, 'c', ['a', 'b'], true];
        yield 'none of overlap' => [Operator::IsNoneOf, ['b', 'c'], ['a', 'b'], false];
        yield 'none of disjoint' => [Operator::IsNoneOf, ['c'], ['a', 'b'], true];
        yield 'filled string' => [Operator::IsFilled, 'abc', null, true];
        yield 'filled zero' => [Operator::IsFilled, 0, null, true];
        yield 'filled string zero' => [Operator::IsFilled, '0', null, true];
        yield 'empty null' => [Operator::IsEmpty, null, null, true];
        yield 'empty whitespace' => [Operator::IsEmpty, '  ', null, true];
        yield 'empty list' => [Operator::IsEmpty, [], null, true];
        yield 'empty false' => [Operator::IsEmpty, false, null, true];
        yield 'not filled' => [Operator::IsFilled, '', null, false];
        yield 'not empty' => [Operator::IsEmpty, 'value', null, false];
        yield 'repeatable filled' => [Operator::IsFilled, [[
            'name' => 'Ada',
        ]], null, true];
        yield 'checked true' => [Operator::IsChecked, true, null, true];
        yield 'checked html' => [Operator::IsChecked, 'on', null, true];
        yield 'checked numeric string' => [Operator::IsChecked, '1', null, true];
        yield 'checked false' => [Operator::IsChecked, false, null, false];
        yield 'checked false string' => [Operator::IsChecked, 'false', null, false];
        yield 'not checked false' => [Operator::IsNotChecked, false, null, true];
        yield 'not checked empty' => [Operator::IsNotChecked, null, null, true];
        yield 'not checked true' => [Operator::IsNotChecked, true, null, false];
        yield 'not checked invalid value' => [Operator::IsNotChecked, 'maybe', null, false];
        yield 'greater than' => [Operator::GreaterThan, '10.5', 10, true];
        yield 'greater equal' => [Operator::GreaterThan, 10, '10', false];
        yield 'greater negative' => [Operator::GreaterThan, -1, -2, true];
        yield 'less than' => [Operator::LessThan, '1.5', 2, true];
        yield 'less equal' => [Operator::LessThan, 2, 2, false];
        yield 'numeric invalid' => [Operator::GreaterThan, 'abc', 1, false];
        yield 'numeric boolean invalid' => [Operator::LessThan, false, 1, false];
        yield 'numeric list invalid' => [Operator::LessThan, [1], 2, false];
        yield 'nonfinite numeric invalid' => [Operator::GreaterThan, INF, 2, false];
        yield 'date normalized' => [Operator::Is, new \DateTimeImmutable('2026-10-30'), '2026-10-30', true];
        yield 'nested answer cannot satisfy negative operator' => [Operator::IsNot, [['a']], 'a', false];
        yield 'object cannot satisfy negative operator' => [Operator::IsNot, new \stdClass(), 'a', false];
    }

    public function testAllAndAny(): void
    {
        $evaluator = new ConditionEvaluator();
        $rules = [
            new ConditionRule(new ConditionFieldReference('step', 'a'), Operator::Is, 'yes'),
            new ConditionRule(new ConditionFieldReference('step', 'b'), Operator::Is, 'yes'),
        ];
        $answers = [
            'step' => [
                'a' => 'yes',
                'b' => 'no',
            ],
        ];
        self::assertFalse($evaluator->isSatisfied(new ConditionSet('all', $rules), $answers));
        self::assertTrue($evaluator->isSatisfied(new ConditionSet('any', $rules), $answers));
        self::assertTrue($evaluator->isSatisfied(new ConditionSet('all', $rules), [
            'step' => [
                'a' => 'yes',
                'b' => 'yes',
            ],
        ]));
        self::assertFalse($evaluator->isSatisfied(new ConditionSet('any', $rules), [
            'step' => [
                'a' => 'no',
                'b' => 'no',
            ],
        ]));
        self::assertTrue($evaluator->isSatisfied(new ConditionSet(), []));
        self::assertFalse($evaluator->isSatisfied(new ConditionSet('any'), []));
    }

    public function testMissingSourcesFailClosedEvenForNegativeOperatorsAndAnyGroups(): void
    {
        $evaluator = new ConditionEvaluator();
        foreach (['all', 'any'] as $match) {
            foreach ([Operator::IsEmpty, Operator::IsNotChecked, Operator::IsNot] as $operator) {
                $conditions = new ConditionSet($match, [
                    new ConditionRule(new ConditionFieldReference('step', 'present'), Operator::Is, 'yes'),
                    new ConditionRule(new ConditionFieldReference('step', 'missing'), $operator, $operator === Operator::IsNot ? 'no' : null),
                ]);
                self::assertFalse($evaluator->isSatisfied($conditions, [
                    'step' => [
                        'present' => 'yes',
                    ],
                ]));
            }
        }
    }
}
