<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Payment\Domain\Model;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Shared\Domain\Money\Money;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;

final class SubmissionPaymentTest extends TestCase
{
    public function testNewPaymentIsOpenAndCopiesTheAmount(): void
    {
        $payment = new SubmissionPayment(new Submission(new \Yiggle\Hive\Form\Domain\Model\Form(), 's'), 1250, 'eur', 'mollie');

        self::assertSame(PaymentStatus::Open, $payment->getStatus());
        self::assertTrue($payment->getAmount()->equals(new Money(1250, 'EUR')));
        self::assertSame('EUR', $payment->getCurrency());
        self::assertNull($payment->getStartedAt());
    }

    public function testCompletionStampsPaidAtOnce(): void
    {
        $payment = new SubmissionPayment(new Submission(new \Yiggle\Hive\Form\Domain\Model\Form(), 's'), 1000, 'EUR', 'test');
        $paidAt = new \DateTimeImmutable('2026-01-01 10:00');

        self::assertTrue($payment->transitionTo(PaymentStatus::Completed, $paidAt));
        self::assertFalse($payment->transitionTo(PaymentStatus::Completed, new \DateTimeImmutable('2026-01-02')));
        self::assertSame($paidAt, $payment->getPaidAt());
    }

    public function testCompletedPaymentCanOnlyBeRefunded(): void
    {
        $payment = new SubmissionPayment(new Submission(new \Yiggle\Hive\Form\Domain\Model\Form(), 's'), 1000, 'EUR', 'test');
        $payment->transitionTo(PaymentStatus::Completed);

        self::assertFalse($payment->transitionTo(PaymentStatus::Failed));
        self::assertSame(PaymentStatus::Completed, $payment->getStatus());
        self::assertTrue($payment->transitionTo(PaymentStatus::Refunded));
        self::assertNotNull($payment->getRefundedAt());
        self::assertFalse($payment->transitionTo(PaymentStatus::Completed));
    }

    public function testStartingAHoldReplacesThePreviousOne(): void
    {
        $submission = new Submission(new \Yiggle\Hive\Form\Domain\Model\Form(), 's');
        self::assertNull($submission->getHoldStartedAt());

        $submission->startHold(new \DateTimeImmutable('2026-01-01 10:00'));
        $submission->startHold(new \DateTimeImmutable('2026-01-01 11:00'));

        self::assertEquals(new \DateTimeImmutable('2026-01-01 11:00'), $submission->getHoldStartedAt());
    }

    public function testCompletingTheSubmissionStampsCompletedAtOnce(): void
    {
        $submission = new Submission(new \Yiggle\Hive\Form\Domain\Model\Form(), 's');
        self::assertSame(SubmissionStatus::Submitted, $submission->getStatus());

        $submission->complete();
        $completedAt = $submission->getCompletedAt();
        $submission->complete();

        self::assertNotNull($completedAt);
        self::assertSame($completedAt, $submission->getCompletedAt());
    }

    public function testAChargebackOnlyGrowsAndNeedsAPaidPayment(): void
    {
        $payment = new SubmissionPayment(new Submission(new \Yiggle\Hive\Form\Domain\Model\Form(), 's'), 1000, 'EUR', 'test');
        $at = new \DateTimeImmutable('2026-12-14 09:00');
        $payment->transitionTo(PaymentStatus::Completed);

        self::assertTrue($payment->recordChargeback(400, $at));
        self::assertFalse($payment->recordChargeback(400, new \DateTimeImmutable()));
        self::assertTrue($payment->recordChargeback(1000, new \DateTimeImmutable()));
        self::assertSame(PaymentStatus::ChargedBack, $payment->getStatus());
        self::assertSame(1000, $payment->getChargedBackMinor());
        self::assertSame($at, $payment->getChargedBackAt());

        $open = new SubmissionPayment(new Submission(new \Yiggle\Hive\Form\Domain\Model\Form(), 't'), 1000, 'EUR', 'test');
        $this->expectException(\LogicException::class);
        $open->recordChargeback(100, $at);
    }
}
