<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\Application\Export;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionEvaluator;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionRule;
use Yiggle\FormWizardBundle\Submission\Application\Export\ExportFieldFilter;
use Yiggle\FormWizardBundle\Submission\Application\Export\SubmissionExportFilter;

final class SubmissionExportFilterTest extends TestCase
{
    private const string STEP = 'step-1';

    private const string GROUP = 'participants';

    public function testWithoutAnswerFiltersEveryRowStays(): void
    {
        self::assertNull(new SubmissionExportFilter()->matchingRows(new ConditionEvaluator(), $this->data()));
    }

    #[DataProvider('topLevelProvider')]
    public function testTopLevelFilterKeepsOrDropsTheSubmission(ConditionOperator $operator, mixed $value, string $field, bool $matches): void
    {
        $filter = $this->filter(new ExportFieldFilter(self::STEP, new ConditionRule(new ConditionFieldReference(self::STEP, $field), $operator, $value)));

        self::assertSame($matches ? null : false, $filter->matchingRows(new ConditionEvaluator(), $this->data()));
    }

    /**
     * @return iterable<string, array{ConditionOperator, mixed, string, bool}>
     */
    public static function topLevelProvider(): iterable
    {
        yield 'is, match' => [ConditionOperator::Is, 'gold', 'level', true];
        yield 'is, no match' => [ConditionOperator::Is, 'silver', 'level', false];
        yield 'is not, match' => [ConditionOperator::IsNot, 'silver', 'level', true];
        yield 'is not, no match' => [ConditionOperator::IsNot, 'gold', 'level', false];
        yield 'is one of, match' => [ConditionOperator::IsOneOf, ['silver', 'gold'], 'level', true];
        yield 'is one of, no match' => [ConditionOperator::IsOneOf, ['silver', 'bronze'], 'level', false];
        yield 'is one of on a multi choice, match' => [ConditionOperator::IsOneOf, ['b'], 'extras', true];
        yield 'is none of, match' => [ConditionOperator::IsNoneOf, ['silver', 'bronze'], 'level', true];
        yield 'is none of, no match' => [ConditionOperator::IsNoneOf, ['gold'], 'level', false];
        yield 'is filled, match' => [ConditionOperator::IsFilled, null, 'email', true];
        yield 'is filled, no match' => [ConditionOperator::IsFilled, null, 'remarks', false];
        yield 'is empty, match' => [ConditionOperator::IsEmpty, null, 'remarks', true];
        yield 'is empty, no match' => [ConditionOperator::IsEmpty, null, 'email', false];
        yield 'is checked, match' => [ConditionOperator::IsChecked, null, 'newsletter', true];
        yield 'is checked, no match' => [ConditionOperator::IsChecked, null, 'terms', false];
        yield 'is not checked, match' => [ConditionOperator::IsNotChecked, null, 'terms', true];
        yield 'is not checked, no match' => [ConditionOperator::IsNotChecked, null, 'newsletter', false];
        yield 'greater than, match' => [ConditionOperator::GreaterThan, 3, 'tickets', true];
        yield 'greater than, no match' => [ConditionOperator::GreaterThan, 4, 'tickets', false];
        yield 'less than, match' => [ConditionOperator::LessThan, '5', 'tickets', true];
        yield 'less than, no match' => [ConditionOperator::LessThan, 4, 'tickets', false];
        yield 'contains is case insensitive, match' => [ConditionOperator::Contains, 'EXAMPLE', 'email', true];
        yield 'contains, no match' => [ConditionOperator::Contains, 'other.tld', 'email', false];
        yield 'unanswered field never matches' => [ConditionOperator::IsEmpty, null, 'missing', false];
    }

    public function testEveryTopLevelFilterMustMatch(): void
    {
        $filter = $this->filter(
            new ExportFieldFilter(self::STEP, new ConditionRule(new ConditionFieldReference(self::STEP, 'level'), ConditionOperator::Is, 'gold')),
            new ExportFieldFilter(self::STEP, new ConditionRule(new ConditionFieldReference(self::STEP, 'tickets'), ConditionOperator::GreaterThan, 10)),
        );

        self::assertFalse($filter->matchingRows(new ConditionEvaluator(), $this->data()));
    }

    /**
     * @param list<int>|null $expected null when the submission is dropped
     */
    #[DataProvider('rowProvider')]
    public function testRowFilterKeepsOnlyMatchingRows(ConditionOperator $operator, mixed $value, string $field, ?array $expected): void
    {
        $filter = $this->filter($this->rowFilter($field, $operator, $value));

        self::assertSame($expected ?? false, $filter->matchingRows(new ConditionEvaluator(), $this->data()));
    }

    /**
     * @return iterable<string, array{ConditionOperator, mixed, string, ?list<int>}>
     */
    public static function rowProvider(): iterable
    {
        yield 'is' => [ConditionOperator::Is, 'a', 'school', [0, 2]];
        yield 'is not' => [ConditionOperator::IsNot, 'a', 'school', [1]];
        yield 'is one of' => [ConditionOperator::IsOneOf, ['b', 'c'], 'school', [1]];
        yield 'is none of' => [ConditionOperator::IsNoneOf, ['b'], 'school', [0, 2]];
        yield 'is filled' => [ConditionOperator::IsFilled, null, 'diet', [1]];
        yield 'is empty' => [ConditionOperator::IsEmpty, null, 'diet', [0, 2]];
        yield 'is checked' => [ConditionOperator::IsChecked, null, 'photo', [0, 1]];
        yield 'is not checked' => [ConditionOperator::IsNotChecked, null, 'photo', [2]];
        yield 'greater than' => [ConditionOperator::GreaterThan, 8, 'age', [1, 2]];
        yield 'less than' => [ConditionOperator::LessThan, 10, 'age', [0, 1]];
        yield 'contains' => [ConditionOperator::Contains, 'VEG', 'diet', [1]];
        yield 'no row matches drops the submission' => [ConditionOperator::Is, 'z', 'school', null];
    }

    public function testRowFiltersIntersect(): void
    {
        $filter = $this->filter(
            $this->rowFilter('school', ConditionOperator::Is, 'a'),
            $this->rowFilter('age', ConditionOperator::GreaterThan, 8),
        );

        self::assertSame([2], $filter->matchingRows(new ConditionEvaluator(), $this->data()));
    }

    public function testDisjointRowFiltersDropTheSubmission(): void
    {
        $filter = $this->filter(
            $this->rowFilter('school', ConditionOperator::Is, 'b'),
            $this->rowFilter('photo', ConditionOperator::IsNotChecked, null),
        );

        self::assertFalse($filter->matchingRows(new ConditionEvaluator(), $this->data()));
    }

    public function testRowFilterCanReferToTopLevelAnswers(): void
    {
        $filter = $this->filter(new ExportFieldFilter(
            self::STEP,
            new ConditionRule(new ConditionFieldReference(self::STEP, 'level'), ConditionOperator::Is, 'gold'),
            self::GROUP,
        ));

        self::assertSame([0, 1, 2], $filter->matchingRows(new ConditionEvaluator(), $this->data()));
    }

    public function testFailingTopLevelFilterDropsTheSubmissionDespiteMatchingRows(): void
    {
        $filter = $this->filter(
            $this->rowFilter('school', ConditionOperator::Is, 'a'),
            new ExportFieldFilter(self::STEP, new ConditionRule(new ConditionFieldReference(self::STEP, 'level'), ConditionOperator::Is, 'silver')),
        );

        self::assertFalse($filter->matchingRows(new ConditionEvaluator(), $this->data()));
    }

    public function testRowIndexesFollowTheRowOrderNotTheStoredKeys(): void
    {
        $data = $this->data();
        $data[self::STEP][self::GROUP] = [
            'row-x' => [
                'school' => 'b',
            ],
            'row-y' => [
                'school' => 'a',
            ],
        ];

        self::assertSame([1], $this->filter($this->rowFilter('school', ConditionOperator::Is, 'a'))->matchingRows(new ConditionEvaluator(), $data));
    }

    public function testMissingOrInvalidGroupDropsTheSubmission(): void
    {
        $filter = $this->filter($this->rowFilter('school', ConditionOperator::IsEmpty, null));
        $data = $this->data();

        unset($data[self::STEP][self::GROUP]);
        self::assertFalse($filter->matchingRows(new ConditionEvaluator(), $data));

        $data[self::STEP][self::GROUP] = 'not rows';
        self::assertFalse($filter->matchingRows(new ConditionEvaluator(), $data));
    }

    private function filter(ExportFieldFilter ...$fields): SubmissionExportFilter
    {
        return new SubmissionExportFilter(fields: array_values($fields));
    }

    private function rowFilter(string $field, ConditionOperator $operator, mixed $value): ExportFieldFilter
    {
        return new ExportFieldFilter(
            self::STEP,
            new ConditionRule(new ConditionFieldReference(ConditionFieldReference::CURRENT_ROW, $field), $operator, $value),
            self::GROUP,
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function data(): array
    {
        return [
            self::STEP => [
                'level' => 'gold',
                'extras' => ['a', 'b'],
                'email' => 'jan@example.com',
                'remarks' => '',
                'newsletter' => true,
                'terms' => false,
                'tickets' => 4,
                self::GROUP => [
                    [
                        'school' => 'a',
                        'age' => 7,
                        'diet' => '',
                        'photo' => true,
                    ],
                    [
                        'school' => 'b',
                        'age' => 9,
                        'diet' => 'vegetarian',
                        'photo' => '1',
                    ],
                    [
                        'school' => 'a',
                        'age' => 11,
                        'diet' => null,
                        'photo' => false,
                    ],
                ],
            ],
        ];
    }
}
