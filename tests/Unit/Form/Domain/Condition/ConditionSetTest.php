<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Domain\Condition;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionRule;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionSet;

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
}
