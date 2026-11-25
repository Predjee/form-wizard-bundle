<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Mail\Application\Confirmation;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Mail\Application\Confirmation\ConfirmationResender;
use Yiggle\FormWizardBundle\Mail\Application\Confirmation\ConfirmationResult;
use Yiggle\FormWizardBundle\Mail\Application\Port\CustomerMailerInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\SentMailLogInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\SubmissionMailerInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

#[CoversClass(ConfirmationResender::class)]
final class ConfirmationResenderTest extends TestCase
{
    public function testNeverSentConfirmationSendsAllMailsAndKeepsTheClaim(): void
    {
        $submission = $this->submission(SubmissionStatus::Completed);
        $log = $this->createMock(SentMailLogInterface::class);
        $log->expects(self::once())->method('claim')->with($submission, 'confirmation')->willReturn(true);
        $log->expects(self::never())->method('release');
        $notifications = $this->createMock(SubmissionMailerInterface::class);
        $notifications->expects(self::once())->method('sendSubmissionMails')->with($submission->getForm(), $submission);
        $customer = $this->createMock(CustomerMailerInterface::class);
        $customer->expects(self::never())->method('sendCustomerMail');

        self::assertSame(ConfirmationResult::SentAll, new ConfirmationResender($log, $notifications, $customer)->resend($submission));
    }

    public function testAlreadySentConfirmationGoesToTheCustomerOnly(): void
    {
        $submission = $this->submission(SubmissionStatus::Completed);
        $log = $this->createStub(SentMailLogInterface::class);
        $log->method('claim')->willReturn(false);
        $notifications = $this->createMock(SubmissionMailerInterface::class);
        $notifications->expects(self::never())->method('sendSubmissionMails');
        $customer = $this->createMock(CustomerMailerInterface::class);
        $customer->expects(self::once())->method('sendCustomerMail')->with($submission)->willReturn(true);

        self::assertSame(ConfirmationResult::SentToCustomer, new ConfirmationResender($log, $notifications, $customer)->resend($submission));
    }

    public function testAlreadySentWithoutCustomerAddressReportsIt(): void
    {
        $log = $this->createStub(SentMailLogInterface::class);
        $log->method('claim')->willReturn(false);
        $customer = $this->createStub(CustomerMailerInterface::class);
        $customer->method('sendCustomerMail')->willReturn(false);

        $result = new ConfirmationResender($log, $this->createStub(SubmissionMailerInterface::class), $customer)
            ->resend($this->submission(SubmissionStatus::Completed));

        self::assertSame(ConfirmationResult::NoCustomerAddress, $result);
        self::assertFalse($result->isSent());
    }

    public function testUnpaidSubmissionGetsNoConfirmation(): void
    {
        $log = $this->createMock(SentMailLogInterface::class);
        $log->expects(self::never())->method('claim');

        $result = new ConfirmationResender($log, $this->createStub(SubmissionMailerInterface::class), $this->createStub(CustomerMailerInterface::class))
            ->resend($this->submission(SubmissionStatus::AwaitingPayment));

        self::assertSame(ConfirmationResult::NotFinished, $result);
    }

    public function testFailedSendReleasesTheClaimSoTheQueueCanRetry(): void
    {
        $submission = $this->submission(SubmissionStatus::Completed);
        $log = $this->createMock(SentMailLogInterface::class);
        $log->method('claim')->willReturn(true);
        $log->expects(self::once())->method('release')->with($submission, 'confirmation');
        $notifications = $this->createStub(SubmissionMailerInterface::class);
        $notifications->method('sendSubmissionMails')->willThrowException(new \RuntimeException('SMTP down'));

        $this->expectException(\RuntimeException::class);
        new ConfirmationResender($log, $notifications, $this->createStub(CustomerMailerInterface::class))->resend($submission);
    }

    private function submission(SubmissionStatus $status): WizardSubmissionInterface
    {
        $submission = $this->createStub(WizardSubmissionInterface::class);
        $submission->method('getStatus')->willReturn($status);
        $submission->method('getForm')->willReturn($this->createStub(WizardFormInterface::class));

        return $submission;
    }
}
