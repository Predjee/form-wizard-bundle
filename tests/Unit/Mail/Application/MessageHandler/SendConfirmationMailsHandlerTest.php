<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Mail\Application\MessageHandler;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Mail\Application\Confirmation\ConfirmationDelivery;
use Yiggle\FormWizardBundle\Mail\Application\MessageHandler\SendConfirmationMailsHandler;
use Yiggle\FormWizardBundle\Mail\Application\Port\ConfirmationMailerInterface;
use Yiggle\FormWizardBundle\Submission\Application\Message\ProcessSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Tests\Support\Mail\InMemorySentMailLog;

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
