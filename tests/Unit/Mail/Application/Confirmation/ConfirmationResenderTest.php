<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Mail\Application\Confirmation;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Mail\Application\Confirmation\ConfirmationDelivery;
use Yiggle\FormWizardBundle\Mail\Application\Confirmation\ConfirmationResender;
use Yiggle\FormWizardBundle\Mail\Application\Confirmation\ConfirmationResult;
use Yiggle\FormWizardBundle\Mail\Application\Port\ConfirmationMailerInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\CustomerMailerInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Tests\Support\Mail\InMemorySentMailLog;

#[CoversClass(ConfirmationResender::class)]
final class ConfirmationResenderTest extends TestCase
{
    private InMemorySentMailLog $log;

    protected function setUp(): void
    {
        $this->log = new InMemorySentMailLog();
    }

    public function testSendsAndLogsAllMailsThatWereNeverSent(): void
    {
        $mailer = $this->createMock(ConfirmationMailerInterface::class);
        $mailer->expects(self::once())->method('sendAdminMail');
        $mailer->expects(self::once())->method('sendCustomerConfirmation');
        $customerMailer = $this->createMock(CustomerMailerInterface::class);
        $customerMailer->expects(self::never())->method('sendCustomerMail');

        self::assertSame(ConfirmationResult::SentAll, $this->resender($mailer, $customerMailer)->resend($this->submission(SubmissionStatus::Completed)));
        self::assertTrue($this->log->isSent(ConfirmationDelivery::ADMIN_TYPE));
        self::assertTrue($this->log->isSent(ConfirmationDelivery::CUSTOMER_TYPE));
    }

    public function testSendsOnlyTheMissingCustomerMailAfterTheAdminMailWent(): void
    {
        $this->markSent(ConfirmationDelivery::ADMIN_TYPE);
        $mailer = $this->createMock(ConfirmationMailerInterface::class);
        $mailer->expects(self::never())->method('sendAdminMail');
        $mailer->expects(self::once())->method('sendCustomerConfirmation');

        self::assertSame(ConfirmationResult::SentAll, $this->resender($mailer, $this->createStub(CustomerMailerInterface::class))->resend($this->submission(SubmissionStatus::Completed)));
    }

    public function testSendsOnlyTheCustomerMailAgainWhenTheConfirmationWentBefore(): void
    {
        $this->markSent(ConfirmationDelivery::ADMIN_TYPE);
        $this->markSent(ConfirmationDelivery::CUSTOMER_TYPE);
        $mailer = $this->createMock(ConfirmationMailerInterface::class);
        $mailer->expects(self::never())->method('sendAdminMail');
        $mailer->expects(self::never())->method('sendCustomerConfirmation');
        $customerMailer = $this->createMock(CustomerMailerInterface::class);
        $customerMailer->expects(self::once())->method('sendCustomerMail')->willReturn(true);

        self::assertSame(ConfirmationResult::SentToCustomer, $this->resender($mailer, $customerMailer)->resend($this->submission(SubmissionStatus::Completed)));
    }

    public function testReportsAMissingCustomerAddress(): void
    {
        $this->markSent(ConfirmationDelivery::ADMIN_TYPE);
        $this->markSent(ConfirmationDelivery::CUSTOMER_TYPE);
        $customerMailer = $this->createStub(CustomerMailerInterface::class);
        $customerMailer->method('sendCustomerMail')->willReturn(false);

        self::assertSame(ConfirmationResult::NoCustomerAddress, $this->resender($this->createStub(ConfirmationMailerInterface::class), $customerMailer)
            ->resend($this->submission(SubmissionStatus::Completed)));
    }

    public function testDoesNotSendForAnUnfinishedSubmission(): void
    {
        $mailer = $this->createMock(ConfirmationMailerInterface::class);
        $mailer->expects(self::never())->method('sendAdminMail');

        self::assertSame(ConfirmationResult::NotFinished, $this->resender($mailer, $this->createStub(CustomerMailerInterface::class))
            ->resend($this->submission(SubmissionStatus::AwaitingPayment)));
        self::assertFalse($this->log->isClaimed(ConfirmationDelivery::ADMIN_TYPE));
    }

    public function testFreesTheClaimWhenSendingFails(): void
    {
        $mailer = $this->createStub(ConfirmationMailerInterface::class);
        $mailer->method('sendCustomerConfirmation')->willThrowException(new \RuntimeException('SMTP down'));

        try {
            $this->resender($mailer, $this->createStub(CustomerMailerInterface::class))->resend($this->submission(SubmissionStatus::Completed));
            self::fail('The failure must reach the admin.');
        } catch (\RuntimeException) {
        }

        self::assertTrue($this->log->isSent(ConfirmationDelivery::ADMIN_TYPE));
        self::assertFalse($this->log->isClaimed(ConfirmationDelivery::CUSTOMER_TYPE));
    }

    private function resender(ConfirmationMailerInterface $mailer, CustomerMailerInterface $customerMailer): ConfirmationResender
    {
        return new ConfirmationResender(new ConfirmationDelivery($this->log, $mailer), $customerMailer);
    }

    private function markSent(string $type): void
    {
        $submission = $this->submission(SubmissionStatus::Completed);
        $this->log->claim($submission, $type);
        $this->log->markSent($submission, $type);
    }

    private function submission(SubmissionStatus $status): WizardSubmissionInterface
    {
        $submission = $this->createStub(WizardSubmissionInterface::class);
        $submission->method('getStatus')->willReturn($status);

        return $submission;
    }
}
