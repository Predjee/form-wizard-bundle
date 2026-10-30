<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Application\MessageHandler;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Application\Contract\NotificationDispatcherInterface;
use Yiggle\FormWizardBundle\Application\Contract\NotificationLogInterface;
use Yiggle\FormWizardBundle\Application\Contract\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Application\MessageHandler\ProcessSubmissionHandler;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Message\ProcessSubmission;

#[CoversClass(ProcessSubmissionHandler::class)]
final class ProcessSubmissionHandlerTest extends TestCase
{
    public function testItDispatchesNotifications(): void
    {
        $repository = $this->createMock(WizardSubmissionRepositoryInterface::class);
        $notifications = $this->createMock(NotificationDispatcherInterface::class);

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
            ->method('dispatchNotifications')
            ->with($wizard, $submission);

        $handler = new ProcessSubmissionHandler(
            $repository,
            $notifications,
            $this->log(true),
        );

        $handler(new ProcessSubmission('sub-123'));
    }

    public function testItDoesNothingWhenSubmissionIsMissing(): void
    {
        $repository = $this->createMock(WizardSubmissionRepositoryInterface::class);
        $notifications = $this->createMock(NotificationDispatcherInterface::class);

        $repository
            ->expects(self::once())
            ->method('findByUuid')
            ->with('missing')
            ->willReturn(null);

        $notifications
            ->expects(self::never())
            ->method('dispatchNotifications');

        $handler = new ProcessSubmissionHandler(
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
        $notifications = $this->createMock(NotificationDispatcherInterface::class);
        $notifications->expects(self::never())->method('dispatchNotifications');

        new ProcessSubmissionHandler($repository, $notifications, $this->log(false))(new ProcessSubmission('sub-123'));
    }

    public function testFailedDeliveryCanBeRetried(): void
    {
        $submission = $this->createStub(WizardSubmissionInterface::class);
        $repository = $this->createStub(WizardSubmissionRepositoryInterface::class);
        $repository->method('findByUuid')->willReturn($submission);
        $notifications = $this->createStub(NotificationDispatcherInterface::class);
        $notifications->method('dispatchNotifications')->willThrowException(new \RuntimeException('SMTP down'));
        $log = $this->createMock(NotificationLogInterface::class);
        $log->method('claim')->willReturn(true);
        $log->expects(self::once())->method('release')->with($submission, ProcessSubmissionHandler::TYPE);

        $this->expectException(\RuntimeException::class);
        new ProcessSubmissionHandler($repository, $notifications, $log)(new ProcessSubmission('sub-123'));
    }

    private function log(bool $claimed): NotificationLogInterface
    {
        $log = $this->createStub(NotificationLogInterface::class);
        $log->method('claim')->willReturn($claimed);

        return $log;
    }
}
