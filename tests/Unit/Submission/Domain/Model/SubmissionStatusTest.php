<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Domain\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;

final class SubmissionStatusTest extends TestCase
{
    #[DataProvider('transitions')]
    public function testTransitions(SubmissionStatus $from, SubmissionStatus $to, bool $allowed): void
    {
        self::assertSame($allowed, $from->canTransitionTo($to));
    }

    /**
     * @return iterable<string, array{SubmissionStatus, SubmissionStatus, bool}>
     */
    public static function transitions(): iterable
    {
        yield 'submitted to awaiting payment' => [SubmissionStatus::Submitted, SubmissionStatus::AwaitingPayment, true];
        yield 'submitted to completed' => [SubmissionStatus::Submitted, SubmissionStatus::Completed, true];
        yield 'awaiting payment to completed' => [SubmissionStatus::AwaitingPayment, SubmissionStatus::Completed, true];
        yield 'awaiting payment to cancelled' => [SubmissionStatus::AwaitingPayment, SubmissionStatus::Cancelled, true];
        yield 'completed stays completed' => [SubmissionStatus::Completed, SubmissionStatus::Completed, true];
        yield 'completed can be cancelled' => [SubmissionStatus::Completed, SubmissionStatus::Cancelled, true];
        yield 'submitted can be cancelled' => [SubmissionStatus::Submitted, SubmissionStatus::Cancelled, true];
        yield 'completed cannot await payment again' => [SubmissionStatus::Completed, SubmissionStatus::AwaitingPayment, false];
        yield 'cancelled cannot complete' => [SubmissionStatus::Cancelled, SubmissionStatus::Completed, false];
        yield 'cancelled cannot await payment' => [SubmissionStatus::Cancelled, SubmissionStatus::AwaitingPayment, false];
    }

    public function testOnlyACancelledSubmissionCannotBeCancelled(): void
    {
        self::assertSame(
            [SubmissionStatus::Cancelled],
            array_values(array_filter(SubmissionStatus::cases(), static fn (SubmissionStatus $status): bool => ! $status->canBeCancelled())),
        );
    }

    public function testOnlyCompletedAndCancelledAreFinal(): void
    {
        self::assertSame(
            [SubmissionStatus::Completed, SubmissionStatus::Cancelled],
            array_values(array_filter(SubmissionStatus::cases(), static fn (SubmissionStatus $status): bool => $status->isFinal())),
        );
    }
}
