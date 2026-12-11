<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Notification\Application\Mail\MessageHandler;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Yiggle\Hive\Form\Domain\Mail\StatusMail;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Notification\Application\Mail\Message\SendStatusMail;
use Yiggle\Hive\Notification\Application\Mail\MessageHandler\SendStatusMailHandler;
use Yiggle\Hive\Notification\Application\Mail\Port\SentMailLogInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\StatusMailerInterface;
use Yiggle\Hive\Notification\Application\Mail\Type\LifecycleMailTypeRegistry;
use Yiggle\Hive\Payment\Application\Mail\PaymentMailTypes;
use Yiggle\Hive\Payment\Domain\Mail\StatusMailType;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;
use Yiggle\Hive\Tests\Support\Payment\InMemorySubmissionPayments;
use Yiggle\Hive\Tests\Support\Submission\Submissions;

final class SendStatusMailHandlerTest extends TestCase
{
    private InMemorySubmissionPayments $payments;

    private MockClock $clock;

    #[\Override]
    protected function setUp(): void
    {
        $this->payments = new InMemorySubmissionPayments();
        $this->clock = new MockClock();
    }

    #[DataProvider('cases')]
    public function testSendsOnlyWhenDue(StatusMailType $type, bool $enabled, PaymentStatus $status, string $age, bool $expectSent): void
    {
        $submission = $this->submission($type, $enabled, $status, $age);
        $mailer = $this->createMock(StatusMailerInterface::class);
        $mailer->expects($expectSent ? self::once() : self::never())->method('sendStatusMail')->with($submission, $type)->willReturn(true);

        $this->handler($submission, $this->log(true), $mailer)(new SendStatusMail('sub', $type->value));
    }

    /**
     * @return iterable<string, array{StatusMailType, bool, PaymentStatus, string, bool}>
     */
    public static function cases(): iterable
    {
        yield 'failed' => [StatusMailType::PaymentFailed, true, PaymentStatus::Cancelled, '-1 minute', true];
        yield 'failed but switched off' => [StatusMailType::PaymentFailed, false, PaymentStatus::Failed, '-1 minute', false];
        yield 'failed but paid in the meantime' => [StatusMailType::PaymentFailed, true, PaymentStatus::Completed, '-1 minute', false];
        yield 'reminder when due' => [StatusMailType::PaymentReminder, true, PaymentStatus::Open, '-25 hours', true];
        yield 'reminder too early' => [StatusMailType::PaymentReminder, true, PaymentStatus::Open, '-2 hours', false];
        yield 'reminder after payment' => [StatusMailType::PaymentReminder, true, PaymentStatus::Completed, '-25 hours', false];
    }

    public function testAlreadySentMailIsNotSentAgain(): void
    {
        $submission = $this->submission(StatusMailType::PaymentFailed, true, PaymentStatus::Failed, '-1 minute');
        $mailer = $this->createMock(StatusMailerInterface::class);
        $mailer->expects(self::never())->method('sendStatusMail');

        $this->handler($submission, $this->log(false), $mailer)(new SendStatusMail('sub', 'payment_failed'));
    }

    public function testSentMailIsMarkedSent(): void
    {
        $submission = $this->submission(StatusMailType::PaymentFailed, true, PaymentStatus::Failed, '-1 minute');
        $mailer = $this->createStub(StatusMailerInterface::class);
        $mailer->method('sendStatusMail')->willReturn(true);
        $log = $this->createMock(SentMailLogInterface::class);
        $log->method('claim')->willReturn(true);
        $log->expects(self::once())->method('markSent')->with($submission, 'payment_failed');
        $log->expects(self::never())->method('release');

        $this->handler($submission, $log, $mailer)(new SendStatusMail('sub', 'payment_failed'));
    }

    public function testReservationIsFreedWhenNothingWasSent(): void
    {
        $submission = $this->submission(StatusMailType::PaymentFailed, true, PaymentStatus::Failed, '-1 minute');
        $mailer = $this->createStub(StatusMailerInterface::class);
        $mailer->method('sendStatusMail')->willReturn(false);
        $log = $this->createMock(SentMailLogInterface::class);
        $log->method('claim')->willReturn(true);
        $log->expects(self::once())->method('release')->with($submission, 'payment_failed');
        $log->expects(self::never())->method('markSent');

        $this->handler($submission, $log, $mailer)(new SendStatusMail('sub', 'payment_failed'));
    }

    public function testUnknownTypeIsIgnored(): void
    {
        $mailer = $this->createMock(StatusMailerInterface::class);
        $mailer->expects(self::never())->method('sendStatusMail');

        $this->handler($this->submission(StatusMailType::PaymentFailed, true, PaymentStatus::Failed, '-1 minute'), $this->log(true), $mailer)(new SendStatusMail('sub', 'other'));
    }

    private function handler(SubmissionInterface $submission, SentMailLogInterface $log, StatusMailerInterface $mailer): SendStatusMailHandler
    {
        $repository = $this->createStub(SubmissionRepositoryInterface::class);
        $repository->method('findByUuid')->willReturn($submission);

        return new SendStatusMailHandler($repository, $log, $mailer, new LifecycleMailTypeRegistry([new PaymentMailTypes($this->payments)]), $this->clock);
    }

    private function log(bool $claimed): SentMailLogInterface
    {
        $log = $this->createStub(SentMailLogInterface::class);
        $log->method('claim')->willReturn($claimed);

        return $log;
    }

    private function submission(StatusMailType $type, bool $enabled, PaymentStatus $status, string $age): SubmissionInterface
    {
        $wizard = new Form('form');
        $wizard->changeMailSettings($wizard->getMailSettings()->withStatusMail($type, new StatusMail($enabled)));
        $submission = Submissions::make($wizard, status: $status === PaymentStatus::Completed ? SubmissionStatus::Completed : SubmissionStatus::AwaitingPayment);
        $payment = new SubmissionPayment(Submission::of($submission), 1000, 'EUR', 'test');
        $payment->transitionTo($status);
        $this->payments->add($payment);
        $this->clock = new MockClock($submission->getCreatedAt()->modify(str_replace('-', '+', $age)));

        return $submission;
    }
}
