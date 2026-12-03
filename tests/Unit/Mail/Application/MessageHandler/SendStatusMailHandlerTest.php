<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Mail\Application\MessageHandler;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Application\Mail\PaymentMailTypes;
use Yiggle\FormWizardBundle\Commerce\Domain\Mail\StatusMailType;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Form\Domain\Mail\StatusMail;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Mail\Application\Message\SendStatusMail;
use Yiggle\FormWizardBundle\Mail\Application\MessageHandler\SendStatusMailHandler;
use Yiggle\FormWizardBundle\Mail\Application\Port\SentMailLogInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\StatusMailerInterface;
use Yiggle\FormWizardBundle\Mail\Application\Type\LifecycleMailTypeRegistry;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemorySubmissionPayments;

final class SendStatusMailHandlerTest extends TestCase
{
    private InMemorySubmissionPayments $payments;

    #[\Override]
    protected function setUp(): void
    {
        $this->payments = new InMemorySubmissionPayments();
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

    private function handler(WizardSubmissionInterface $submission, SentMailLogInterface $log, StatusMailerInterface $mailer): SendStatusMailHandler
    {
        $repository = $this->createStub(WizardSubmissionRepositoryInterface::class);
        $repository->method('findByUuid')->willReturn($submission);

        return new SendStatusMailHandler($repository, $log, $mailer, new LifecycleMailTypeRegistry([new PaymentMailTypes($this->payments)]));
    }

    private function log(bool $claimed): SentMailLogInterface
    {
        $log = $this->createStub(SentMailLogInterface::class);
        $log->method('claim')->willReturn($claimed);

        return $log;
    }

    private function submission(StatusMailType $type, bool $enabled, PaymentStatus $status, string $age): WizardSubmissionInterface
    {
        $wizard = new WizardForm('form');
        $wizard->setMailSettings($wizard->getMailSettings()->withStatusMail($type, new StatusMail($enabled)));
        $submission = $this->createStub(WizardSubmissionInterface::class);
        $payment = new SubmissionPayment($submission, 1000, 'EUR', 'test');
        $payment->transitionTo($status);
        $submission->method('getForm')->willReturn($wizard);
        $submission->method('getStatus')->willReturn($status === PaymentStatus::Completed ? SubmissionStatus::Completed : SubmissionStatus::AwaitingPayment);
        $this->payments->add($payment);
        $submission->method('getCreatedAt')->willReturn(new \DateTimeImmutable($age));

        return $submission;
    }
}
