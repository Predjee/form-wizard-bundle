<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Domain\Entity\WizardSubmission;
use Yiggle\FormWizardBundle\Domain\Submission\SubmissionStatus;

final class SubmissionPaymentTest extends TestCase
{
    public function testNewPaymentIsOpenAndCopiesTheAmount(): void
    {
        $payment = new SubmissionPayment(new WizardSubmission('s'), 1250, 'eur', 'mollie');

        self::assertSame(PaymentStatus::Open, $payment->getStatus());
        self::assertSame('12.50', $payment->getAmount());
        self::assertSame('EUR', $payment->getCurrency());
        self::assertNull($payment->getStartedAt());
    }

    public function testCompletionStampsPaidAtOnce(): void
    {
        $payment = new SubmissionPayment(new WizardSubmission('s'), 1000, 'EUR', 'test');
        $paidAt = new \DateTimeImmutable('2026-01-01 10:00');

        self::assertTrue($payment->transitionTo(PaymentStatus::Completed, $paidAt));
        self::assertFalse($payment->transitionTo(PaymentStatus::Completed, new \DateTimeImmutable('2026-01-02')));
        self::assertSame($paidAt, $payment->getPaidAt());
    }

    public function testCompletedPaymentCanOnlyBeRefunded(): void
    {
        $payment = new SubmissionPayment(new WizardSubmission('s'), 1000, 'EUR', 'test');
        $payment->transitionTo(PaymentStatus::Completed);

        self::assertFalse($payment->transitionTo(PaymentStatus::Failed));
        self::assertSame(PaymentStatus::Completed, $payment->getStatus());
        self::assertTrue($payment->transitionTo(PaymentStatus::Refunded));
        self::assertNotNull($payment->getRefundedAt());
        self::assertFalse($payment->transitionTo(PaymentStatus::Completed));
    }

    public function testLatestPaymentIsTheLastAttempt(): void
    {
        $submission = new WizardSubmission('s');
        self::assertNull($submission->getLatestPayment());

        $first = new SubmissionPayment($submission, 1000, 'EUR', 'test');
        $retry = new SubmissionPayment($submission, 1000, 'EUR', 'test');
        $submission->addPayment($first)->addPayment($retry)->addPayment($first);

        self::assertSame([$first, $retry], $submission->getPayments());
        self::assertSame($retry, $submission->getLatestPayment());
    }

    public function testPaymentOfAnotherSubmissionIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new WizardSubmission('a')->addPayment(new SubmissionPayment(new WizardSubmission('b'), 1000, 'EUR', 'test'));
    }

    public function testCompletingTheSubmissionStampsCompletedAtOnce(): void
    {
        $submission = new WizardSubmission('s');
        self::assertSame(SubmissionStatus::Submitted, $submission->getStatus());

        $submission->setStatus(SubmissionStatus::Completed);
        $completedAt = $submission->getCompletedAt();
        $submission->setStatus(SubmissionStatus::Completed);

        self::assertNotNull($completedAt);
        self::assertSame($completedAt, $submission->getCompletedAt());
    }
}
