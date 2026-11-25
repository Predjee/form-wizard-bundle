<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Mail\Application\MessageHandler;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Mail\Application\MessageHandler\SendConfirmationMailsHandler;
use Yiggle\FormWizardBundle\Mail\Application\Port\SentMailLogInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\SubmissionMailerInterface;
use Yiggle\FormWizardBundle\Submission\Application\Message\ProcessSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

#[CoversClass(SendConfirmationMailsHandler::class)]
final class SendConfirmationMailsHandlerTest extends TestCase
{
    public function testItDispatchesNotifications(): void
    {
        $repository = $this->createMock(WizardSubmissionRepositoryInterface::class);
        $notifications = $this->createMock(SubmissionMailerInterface::class);

        $wizard = $this->createStub(WizardFormInterface::class);
        $submission = $this->createStub(WizardSubmissionInterface::class);

        $submission->method('getForm')->willReturn($wizard);

        $repository
            ->expects(self::once())
            ->method('findByUuid')
            ->with('sub-123')
            ->willReturn($submission);

        $notifications
            ->expects(self::once())
            ->method('sendSubmissionMails')
            ->with($wizard, $submission);

        $handler = new SendConfirmationMailsHandler(
            $repository,
            $notifications,
            $this->log(true),
        );

        $handler(new ProcessSubmission('sub-123'));
    }

    public function testItDoesNothingWhenSubmissionIsMissing(): void
    {
        $repository = $this->createMock(WizardSubmissionRepositoryInterface::class);
        $notifications = $this->createMock(SubmissionMailerInterface::class);

        $repository
            ->expects(self::once())
            ->method('findByUuid')
            ->with('missing')
            ->willReturn(null);

        $notifications
            ->expects(self::never())
            ->method('sendSubmissionMails');

        $handler = new SendConfirmationMailsHandler(
            $repository,
            $notifications,
            $this->log(true),
        );

        $handler(new ProcessSubmission('missing'));
    }

    public function testItSendsTheConfirmationOnlyOnce(): void
    {
        $repository = $this->createStub(WizardSubmissionRepositoryInterface::class);
        $repository->method('findByUuid')->willReturn($this->createStub(WizardSubmissionInterface::class));
        $notifications = $this->createMock(SubmissionMailerInterface::class);
        $notifications->expects(self::never())->method('sendSubmissionMails');

        new SendConfirmationMailsHandler($repository, $notifications, $this->log(false))(new ProcessSubmission('sub-123'));
    }

    public function testFailedDeliveryCanBeRetried(): void
    {
        $submission = $this->createStub(WizardSubmissionInterface::class);
        $repository = $this->createStub(WizardSubmissionRepositoryInterface::class);
        $repository->method('findByUuid')->willReturn($submission);
        $notifications = $this->createStub(SubmissionMailerInterface::class);
        $notifications->method('sendSubmissionMails')->willThrowException(new \RuntimeException('SMTP down'));
        $log = $this->createMock(SentMailLogInterface::class);
        $log->method('claim')->willReturn(true);
        $log->expects(self::once())->method('release')->with($submission, SendConfirmationMailsHandler::TYPE);

        $this->expectException(\RuntimeException::class);
        new SendConfirmationMailsHandler($repository, $notifications, $log)(new ProcessSubmission('sub-123'));
    }

    private function log(bool $claimed): SentMailLogInterface
    {
        $log = $this->createStub(SentMailLogInterface::class);
        $log->method('claim')->willReturn($claimed);

        return $log;
    }
}
