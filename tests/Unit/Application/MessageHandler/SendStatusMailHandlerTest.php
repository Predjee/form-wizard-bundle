<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Application\MessageHandler;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Application\Contract\NotificationLogInterface;
use Yiggle\FormWizardBundle\Application\Contract\StatusMailerInterface;
use Yiggle\FormWizardBundle\Application\Mail\LifecycleMailTypeRegistry;
use Yiggle\FormWizardBundle\Application\MessageHandler\SendStatusMailHandler;
use Yiggle\FormWizardBundle\Commerce\Application\Mail\PaymentMailTypes;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Commerce\Domain\Notification\StatusMailType;
use Yiggle\FormWizardBundle\Domain\Notification\StatusMail;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Message\SendStatusMail;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Tests\Unit\Commerce\InMemorySubmissionPayments;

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

    public function testReservationIsFreedWhenNothingWasSent(): void
    {
        $submission = $this->submission(StatusMailType::PaymentFailed, true, PaymentStatus::Failed, '-1 minute');
        $mailer = $this->createStub(StatusMailerInterface::class);
        $mailer->method('sendStatusMail')->willReturn(false);
        $log = $this->createMock(NotificationLogInterface::class);
        $log->method('claim')->willReturn(true);
        $log->expects(self::once())->method('release')->with($submission, 'payment_failed');

        $this->handler($submission, $log, $mailer)(new SendStatusMail('sub', 'payment_failed'));
    }

    public function testUnknownTypeIsIgnored(): void
    {
        $mailer = $this->createMock(StatusMailerInterface::class);
        $mailer->expects(self::never())->method('sendStatusMail');

        $this->handler($this->submission(StatusMailType::PaymentFailed, true, PaymentStatus::Failed, '-1 minute'), $this->log(true), $mailer)(new SendStatusMail('sub', 'other'));
    }

    private function handler(WizardSubmissionInterface $submission, NotificationLogInterface $log, StatusMailerInterface $mailer): SendStatusMailHandler
    {
        $repository = $this->createStub(WizardSubmissionRepositoryInterface::class);
        $repository->method('findByUuid')->willReturn($submission);

        return new SendStatusMailHandler($repository, $log, $mailer, new LifecycleMailTypeRegistry([new PaymentMailTypes($this->payments)]));
    }

    private function log(bool $claimed): NotificationLogInterface
    {
        $log = $this->createStub(NotificationLogInterface::class);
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
