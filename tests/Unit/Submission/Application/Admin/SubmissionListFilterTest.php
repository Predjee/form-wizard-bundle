<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Application\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Submission\Application\Admin\SubmissionListFilter;
use Yiggle\Hive\Submission\Domain\Model\FollowUpIsOff;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;

final class SubmissionListFilterTest extends TestCase
{
    public function testEmptyQueryFiltersNothing(): void
    {
        $filter = SubmissionListFilter::fromQuery([], new Form('form'));

        self::assertSame([], $filter->statuses);
        self::assertNull($filter->from);
        self::assertNull($filter->until);
        self::assertNull($filter->handled);
    }

    public function testKeepsOnlyKnownStatuses(): void
    {
        $filter = SubmissionListFilter::fromQuery([
            'status' => 'awaiting_payment, completed,bogus',
        ], new Form('form'));

        self::assertSame([SubmissionStatus::AwaitingPayment, SubmissionStatus::Completed], $filter->statuses);
    }

    public function testPeriodIncludesTheWholeLastDay(): void
    {
        $filter = SubmissionListFilter::fromQuery([
            'createdAt' => [
                'from' => '2026-03-01T12:34:00+01:00',
                'to' => '2026-03-31',
            ],
        ], new Form('form'));

        self::assertSame('2026-03-01 00:00:00', $filter->from?->format('Y-m-d H:i:s'));
        self::assertSame('2026-04-01 00:00:00', $filter->until?->format('Y-m-d H:i:s'));
    }

    public function testIgnoresEmptyOrInvalidDates(): void
    {
        $filter = SubmissionListFilter::fromQuery([
            'createdAt' => [
                'from' => '',
                'to' => 'not-a-date',
            ],
        ], new Form('form'));

        self::assertNull($filter->from);
        self::assertNull($filter->until);
    }

    #[DataProvider('handledValues')]
    public function testReadsHandledFlag(mixed $value, ?bool $expected): void
    {
        self::assertSame($expected, SubmissionListFilter::fromQuery([
            'handled' => $value,
        ], self::followedUp())->handled);
    }

    public function testAFormWithoutFollowUpHasNoHandledFilter(): void
    {
        $this->expectException(FollowUpIsOff::class);

        SubmissionListFilter::fromQuery([
            'handled' => 'false',
        ], new Form('form'));
    }

    public function testCombinedFiltersLetThroughOnlyWhatBothLetThrough(): void
    {
        $combined = new SubmissionListFilter(
            [SubmissionStatus::Completed, SubmissionStatus::Cancelled],
            from: new \DateTimeImmutable('2026-01-01'),
            uuids: ['a', 'b'],
            answers: [
                'step::ticket' => ['adult', 'child'],
            ],
        )->and(new SubmissionListFilter(
            [SubmissionStatus::Cancelled],
            from: new \DateTimeImmutable('2026-02-01'),
            until: new \DateTimeImmutable('2026-03-01'),
            handled: false,
            uuids: ['b', 'c'],
            answers: [
                'step::ticket' => ['adult'],
                'step::lunch' => ['1'],
            ],
        ));

        self::assertEquals(new SubmissionListFilter(
            [SubmissionStatus::Cancelled],
            new \DateTimeImmutable('2026-02-01'),
            new \DateTimeImmutable('2026-03-01'),
            false,
            ['b'],
            [
                'step::ticket' => ['adult'],
                'step::lunch' => ['1'],
            ],
        ), $combined);
    }

    /**
     * @return iterable<string, array{SubmissionListFilter, SubmissionListFilter}>
     */
    public static function conflicts(): iterable
    {
        yield 'statuses' => [new SubmissionListFilter([SubmissionStatus::Completed]), new SubmissionListFilter([SubmissionStatus::Cancelled])];
        yield 'handled' => [new SubmissionListFilter(handled: true), new SubmissionListFilter(handled: false)];
        yield 'answers' => [new SubmissionListFilter(answers: [
            'step::ticket' => ['adult'],
        ]), new SubmissionListFilter(answers: [
            'step::ticket' => ['child'],
        ])];
    }

    #[DataProvider('conflicts')]
    public function testConflictingFiltersMatchNothing(SubmissionListFilter $one, SubmissionListFilter $other): void
    {
        self::assertTrue($one->and($other)->matchesNothing());
    }

    /**
     * @return iterable<string, array{mixed, ?bool}>
     */
    public static function handledValues(): iterable
    {
        yield 'bool true' => [true, true];
        yield 'string true' => ['true', true];
        yield 'one' => ['1', true];
        yield 'bool false' => [false, false];
        yield 'string false' => ['false', false];
        yield 'zero' => ['0', false];
        yield 'other' => ['yes', null];
    }

    private static function followedUp(): Form
    {
        return new Form('form')->followUpSubmissions(true);
    }
}
