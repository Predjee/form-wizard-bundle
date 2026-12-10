<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Notification\Application\Mail\MessageHandler;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Notification\Application\Mail\Confirmation\ConfirmationDelivery;
use Yiggle\Hive\Notification\Application\Mail\MessageHandler\SendConfirmationMailsHandler;
use Yiggle\Hive\Notification\Application\Mail\Port\ConfirmationMailerInterface;
use Yiggle\Hive\Submission\Application\Message\ProcessSubmission;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\Hive\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\Hive\Tests\Support\Notification\InMemorySentMailLog;

#[CoversClass(SendConfirmationMailsHandler::class)]
final class SendConfirmationMailsHandlerTest extends TestCase
{
    public function testItSendsBothMailsOfTheSubmission(): void
    {
        $submission = $this->createStub(WizardSubmissionInterface::class);
        $repository = $this->createMock(WizardSubmissionRepositoryInterface::class);
        $repository->expects(self::once())->method('findByUuid')->with('sub-123')->willReturn($submission);
        $mailer = $this->createMock(ConfirmationMailerInterface::class);
        $mailer->expects(self::once())->method('sendAdminMail')->with($submission);
        $mailer->expects(self::once())->method('sendCustomerConfirmation')->with($submission);

        $this->handler($repository, $mailer)(new ProcessSubmission('sub-123'));
    }

    public function testItDoesNothingWhenSubmissionIsMissing(): void
    {
        $repository = $this->createStub(WizardSubmissionRepositoryInterface::class);
        $repository->method('findByUuid')->willReturn(null);
        $mailer = $this->createMock(ConfirmationMailerInterface::class);
        $mailer->expects(self::never())->method('sendAdminMail');
        $mailer->expects(self::never())->method('sendCustomerConfirmation');

        $this->handler($repository, $mailer)(new ProcessSubmission('missing'));
    }

    public function testARedeliveredMessageSendsNothingTwice(): void
    {
        $repository = $this->createStub(WizardSubmissionRepositoryInterface::class);
        $repository->method('findByUuid')->willReturn($this->createStub(WizardSubmissionInterface::class));
        $mailer = $this->createMock(ConfirmationMailerInterface::class);
        $mailer->expects(self::once())->method('sendAdminMail');
        $mailer->expects(self::once())->method('sendCustomerConfirmation');
        $handler = $this->handler($repository, $mailer);

        $handler(new ProcessSubmission('sub-123'));
        $handler(new ProcessSubmission('sub-123'));
    }

    private function handler(WizardSubmissionRepositoryInterface $repository, ConfirmationMailerInterface $mailer): SendConfirmationMailsHandler
    {
        return new SendConfirmationMailsHandler($repository, new ConfirmationDelivery(new InMemorySentMailLog(), $mailer));
    }
}
