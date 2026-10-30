<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\FormWizardBundle\Application\Contract\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Application\Event\WizardSubmissionCompletedEvent;
use Yiggle\FormWizardBundle\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\FormWizardBundle\Application\Service\PaymentProviderMismatch;
use Yiggle\FormWizardBundle\Application\Service\PaymentStatusProcessor;
use Yiggle\FormWizardBundle\Domain\Entity\WizardForm;
use Yiggle\FormWizardBundle\Domain\Entity\WizardSubmission;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;
use Yiggle\FormWizardBundle\Message\ProcessSubmission;
use Yiggle\FormWizardBundle\Tests\Payment\TestPaymentProvider;

final class PaymentStatusProcessorTest extends TestCase
{
    #[DataProviderExternal(PaymentStatusTest::class, 'transitions')]
    public function testStatusTransitions(PaymentStatus $from, PaymentStatus $to, bool $allowed): void
    {
        $submission = $this->submission($from);
        $repo = $this->createMock(WizardSubmissionRepositoryInterface::class);
        $repo->method('findOneByPaymentReference')->with('tr_123')->willReturn($submission);
        $repo->expects($allowed && $from !== $to ? self::once() : self::never())->method('save')->with($submission);
        $provider = new TestPaymentProvider();
        $provider->status = $to;
        $registry = $this->createStub(PaymentProviderRegistryInterface::class);
        $registry->method('get')->willReturn($provider);
        $events = $this->createMock(EventDispatcherInterface::class);
        $bus = $this->createMock(MessageBusInterface::class);
        $completed = $allowed && $from !== PaymentStatus::Completed && $to === PaymentStatus::Completed;
        $events->expects($completed ? self::once() : self::never())->method('dispatch')
            ->with(self::isInstanceOf(WizardSubmissionCompletedEvent::class));
        $bus->expects($completed ? self::once() : self::never())->method('dispatch')
            ->with(self::isInstanceOf(ProcessSubmission::class))
            ->willReturnCallback(static fn (object $message): Envelope => Envelope::wrap($message));

        $processor = new PaymentStatusProcessor($repo, $registry, $events, $bus);
        $expected = $allowed ? $to : $from;
        self::assertSame($expected, $processor->processByTransactionId('test', 'tr_123'));
        self::assertSame($expected, $submission->getStatus());
    }

    public function testProviderMismatchDoesNotContactProviderOrChangeSubmission(): void
    {
        $repo = $this->createMock(WizardSubmissionRepositoryInterface::class);
        $repo->method('findOneByPaymentReference')->willReturn($this->submission(PaymentStatus::Completed));
        $repo->expects(self::never())->method('save');
        $registry = $this->createMock(PaymentProviderRegistryInterface::class);
        $registry->expects(self::never())->method('get');
        $processor = new PaymentStatusProcessor($repo, $registry, $this->createStub(EventDispatcherInterface::class), $this->createStub(MessageBusInterface::class));

        $this->expectException(PaymentProviderMismatch::class);
        $processor->processByTransactionId('other', 'tr_123');
    }

    public function testProviderFailurePreservesStatusAndPropagatesException(): void
    {
        $submission = $this->submission(PaymentStatus::Completed);
        $repo = $this->createMock(WizardSubmissionRepositoryInterface::class);
        $repo->method('findOneByPaymentReference')->willReturn($submission);
        $repo->expects(self::never())->method('save');
        $provider = new TestPaymentProvider();
        $provider->failFetch = true;
        $registry = $this->createStub(PaymentProviderRegistryInterface::class);
        $registry->method('get')->willReturn($provider);
        $processor = new PaymentStatusProcessor($repo, $registry, $this->createStub(EventDispatcherInterface::class), $this->createStub(MessageBusInterface::class));

        try {
            $processor->processByTransactionId('test', 'tr_123');
            self::fail('Expected a provider exception.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Test provider outage.', $exception->getMessage());
            self::assertSame(PaymentStatus::Completed, $submission->getStatus());
        }
    }

    public function testDuplicateCompletedNotificationsDoNotQueueProcessingAgain(): void
    {
        $submission = $this->submission(PaymentStatus::Pending);
        $repo = $this->createMock(WizardSubmissionRepositoryInterface::class);
        $repo->method('findOneByPaymentReference')->willReturn($submission);
        $repo->expects(self::once())->method('save');
        $provider = new TestPaymentProvider();
        $provider->status = PaymentStatus::Completed;
        $registry = $this->createStub(PaymentProviderRegistryInterface::class);
        $registry->method('get')->willReturn($provider);
        $events = $this->createMock(EventDispatcherInterface::class);
        $events->expects(self::once())->method('dispatch');
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')->willReturn(new Envelope(new ProcessSubmission('sub-123')));
        $processor = new PaymentStatusProcessor($repo, $registry, $events, $bus);

        $processor->processByTransactionId('test', 'tr_123');
        $processor->processByTransactionId('test', 'tr_123');
    }

    private function submission(PaymentStatus $status): WizardSubmission
    {
        $submission = new WizardSubmission('sub-123');
        $submission->setForm(new WizardForm('wizard-123'));
        $submission->setProvider('test');
        $submission->setPaymentReference('tr_123');
        $submission->setStatus($status);

        return $submission;
    }
}
