<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Application\Condition;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionEvaluator;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionSet;

/**
 * Runs the cases in tests/Fixtures/condition-cases.json, which tests/js/condition_rules.test.mjs runs as well.
 */
final class SharedConditionCasesTest extends TestCase
{
    /**
     * @param array<string, mixed> $conditions
     * @param array<string, array<string, mixed>> $answers
     */
    #[DataProvider('cases')]
    public function testEvaluatorMatchesSharedCase(array $conditions, array $answers, bool $expected): void
    {
        self::assertSame($expected, new ConditionEvaluator()->isSatisfied(ConditionSet::fromArray($conditions), $answers));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, array<string, mixed>>, bool}>
     */
    public static function cases(): iterable
    {
        /** @var list<array{name: string, conditions: array<string, mixed>, answers: array<string, array<string, mixed>>, expected: bool}> $cases */
        $cases = json_decode((string) file_get_contents(__DIR__ . '/../../../../Fixtures/condition-cases.json'), true, flags: \JSON_THROW_ON_ERROR);

        foreach ($cases as $case) {
            yield $case['name'] => [$case['conditions'], self::withUnsupportedObjects($case['answers']), $case['expected']];
        }
    }

    /**
     * @param array<mixed> $value
     * @return array<mixed>
     */
    private static function withUnsupportedObjects(array $value): array
    {
        return array_map(
            static fn (mixed $item): mixed => match (true) {
                $item === [
                    'unsupported' => true,
                ] => new \stdClass(),
                \is_array($item) => self::withUnsupportedObjects($item),
                default => $item,
            },
            $value,
        );
    }
}
