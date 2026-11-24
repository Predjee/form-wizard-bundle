<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Application\Service;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Application\Contract\CustomerMailerInterface;
use Yiggle\FormWizardBundle\Application\Contract\NotificationDispatcherInterface;
use Yiggle\FormWizardBundle\Application\Contract\NotificationLogInterface;
use Yiggle\FormWizardBundle\Application\Service\ConfirmationResender;
use Yiggle\FormWizardBundle\Application\Service\ConfirmationResult;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

#[CoversClass(ConfirmationResender::class)]
final class ConfirmationResenderTest extends TestCase
{
    public function testNeverSentConfirmationSendsAllMailsAndKeepsTheClaim(): void
    {
        $submission = $this->submission(SubmissionStatus::Completed);
        $log = $this->createMock(NotificationLogInterface::class);
        $log->expects(self::once())->method('claim')->with($submission, 'confirmation')->willReturn(true);
        $log->expects(self::never())->method('release');
        $notifications = $this->createMock(NotificationDispatcherInterface::class);
        $notifications->expects(self::once())->method('dispatchNotifications')->with($submission->getForm(), $submission);
        $customer = $this->createMock(CustomerMailerInterface::class);
        $customer->expects(self::never())->method('sendCustomerMail');

        self::assertSame(ConfirmationResult::SentAll, new ConfirmationResender($log, $notifications, $customer)->resend($submission));
    }

    public function testAlreadySentConfirmationGoesToTheCustomerOnly(): void
    {
        $submission = $this->submission(SubmissionStatus::Completed);
        $log = $this->createStub(NotificationLogInterface::class);
        $log->method('claim')->willReturn(false);
        $notifications = $this->createMock(NotificationDispatcherInterface::class);
        $notifications->expects(self::never())->method('dispatchNotifications');
        $customer = $this->createMock(CustomerMailerInterface::class);
        $customer->expects(self::once())->method('sendCustomerMail')->with($submission)->willReturn(true);

        self::assertSame(ConfirmationResult::SentToCustomer, new ConfirmationResender($log, $notifications, $customer)->resend($submission));
    }

    public function testAlreadySentWithoutCustomerAddressReportsIt(): void
    {
        $log = $this->createStub(NotificationLogInterface::class);
        $log->method('claim')->willReturn(false);
        $customer = $this->createStub(CustomerMailerInterface::class);
        $customer->method('sendCustomerMail')->willReturn(false);

        $result = new ConfirmationResender($log, $this->createStub(NotificationDispatcherInterface::class), $customer)
            ->resend($this->submission(SubmissionStatus::Completed));

        self::assertSame(ConfirmationResult::NoCustomerAddress, $result);
        self::assertFalse($result->isSent());
    }

    public function testUnpaidSubmissionGetsNoConfirmation(): void
    {
        $log = $this->createMock(NotificationLogInterface::class);
        $log->expects(self::never())->method('claim');

        $result = new ConfirmationResender($log, $this->createStub(NotificationDispatcherInterface::class), $this->createStub(CustomerMailerInterface::class))
            ->resend($this->submission(SubmissionStatus::AwaitingPayment));

        self::assertSame(ConfirmationResult::NotFinished, $result);
    }

    public function testFailedSendReleasesTheClaimSoTheQueueCanRetry(): void
    {
        $submission = $this->submission(SubmissionStatus::Completed);
        $log = $this->createMock(NotificationLogInterface::class);
        $log->method('claim')->willReturn(true);
        $log->expects(self::once())->method('release')->with($submission, 'confirmation');
        $notifications = $this->createStub(NotificationDispatcherInterface::class);
        $notifications->method('dispatchNotifications')->willThrowException(new \RuntimeException('SMTP down'));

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
