<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Domain\Condition;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\Hive\Form\Domain\Condition\ConditionOperator;
use Yiggle\Hive\Form\Domain\Condition\ConditionRule;
use Yiggle\Hive\Form\Domain\Condition\ConditionSet;

final class ConditionSetTest extends TestCase
{
    public function testJsonRoundTripPreservesReferencesOperatorsAndValues(): void
    {
        $set = new ConditionSet('any', [
            new ConditionRule(new ConditionFieldReference('step', 'name'), ConditionOperator::IsOneOf, ['a', 'b']),
            new ConditionRule(new ConditionFieldReference('step', 'age'), ConditionOperator::GreaterThan, 18),
            new ConditionRule(new ConditionFieldReference('step', 'accepted'), ConditionOperator::IsChecked),
        ]);
        $data = json_decode(json_encode($set->toArray(), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        self::assertEquals($set, ConditionSet::fromArray($data));
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('invalidSets')]
    public function testMalformedConfigurationIsRejected(array $data): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ConditionSet::fromArray($data);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidSets(): iterable
    {
        $field = [
            'step' => 'step',
            'name' => 'source',
        ];
        yield 'invalid match' => [[
            'match' => 'nested',
            'rules' => [],
        ]];
        yield 'missing rules' => [[
            'match' => 'all',
        ]];
        yield 'nested group' => [[
            'match' => 'all',
            'rules' => [[
                'match' => 'any',
                'rules' => [],
            ]],
        ]];
        yield 'unknown operator' => [[
            'match' => 'all',
            'rules' => [[
                'field' => $field,
                'operator' => 'execute',
            ]],
        ]];
        yield 'empty reference' => [[
            'match' => 'all',
            'rules' => [[
                'field' => [
                    'step' => '',
                    'name' => 'x',
                ],
                'operator' => 'is_empty',
            ]],
        ]];
        yield 'scalar reference' => [[
            'match' => 'all',
            'rules' => [[
                'field' => 'label',
                'operator' => 'is_empty',
            ]],
        ]];
        yield 'missing equality value' => [[
            'match' => 'all',
            'rules' => [[
                'field' => $field,
                'operator' => 'is',
            ]],
        ]];
        yield 'membership scalar' => [[
            'match' => 'all',
            'rules' => [[
                'field' => $field,
                'operator' => 'is_one_of',
                'value' => 'a',
            ]],
        ]];
        yield 'membership nested' => [[
            'match' => 'all',
            'rules' => [[
                'field' => $field,
                'operator' => 'is_none_of',
                'value' => [['a']],
            ]],
        ]];
        yield 'comparison string' => [[
            'match' => 'all',
            'rules' => [[
                'field' => $field,
                'operator' => 'greater_than',
                'value' => 'abc',
            ]],
        ]];
        yield 'unary value' => [[
            'match' => 'all',
            'rules' => [[
                'field' => $field,
                'operator' => 'is_empty',
                'value' => 'a',
            ]],
        ]];
    }

    /**
     * @param list<array{string, ConditionOperator, mixed}> $rules field name, operator and value per rule
     */
    #[DataProvider('contradictions')]
    public function testContradictingAllRulesAreRecognised(string $match, array $rules, bool $contradicts): void
    {
        $set = new ConditionSet($match, array_map(
            static fn (array $rule): ConditionRule => new ConditionRule(new ConditionFieldReference('step', $rule[0]), $rule[1], $rule[2]),
            $rules,
        ));

        self::assertSame($contradicts, $set->contradicts());
    }

    /**
     * @return iterable<string, array{string, list<array{string, ConditionOperator, mixed}>, bool}>
     */
    public static function contradictions(): iterable
    {
        yield 'is A and is B' => ['all', [['size', ConditionOperator::Is, 'a'], ['size', ConditionOperator::Is, 'b']], true];
        yield 'is A twice' => ['all', [['size', ConditionOperator::Is, 'a'], ['size', ConditionOperator::Is, 'a']], false];
        yield 'is A and is not A' => ['all', [['size', ConditionOperator::Is, 'a'], ['size', ConditionOperator::IsNot, 'a']], true];
        yield 'is not A and is A' => ['all', [['size', ConditionOperator::IsNot, 'a'], ['size', ConditionOperator::Is, 'a']], true];
        yield 'is A and is not B' => ['all', [['size', ConditionOperator::Is, 'a'], ['size', ConditionOperator::IsNot, 'b']], false];
        yield 'filled and empty' => ['all', [['name', ConditionOperator::IsFilled, null], ['name', ConditionOperator::IsEmpty, null]], true];
        yield 'checked and not checked' => ['all', [['ok', ConditionOperator::IsNotChecked, null], ['ok', ConditionOperator::IsChecked, null]], true];
        yield 'different fields' => ['all', [['size', ConditionOperator::Is, 'a'], ['colour', ConditionOperator::Is, 'b']], false];
        yield 'any of them' => ['any', [['size', ConditionOperator::Is, 'a'], ['size', ConditionOperator::Is, 'b']], false];
    }
}
