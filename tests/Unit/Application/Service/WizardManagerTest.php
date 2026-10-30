<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Application\Service;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\FormWizardBundle\Application\Contract\EventBusInterface;
use Yiggle\FormWizardBundle\Application\Contract\WizardPaymentInitiatorInterface;
use Yiggle\FormWizardBundle\Application\Contract\WizardSubmissionCreatorInterface;
use Yiggle\FormWizardBundle\Application\Contract\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Application\Data\WizardFlowData;
use Yiggle\FormWizardBundle\Application\Event\WizardSubmissionCompletedEvent;
use Yiggle\FormWizardBundle\Application\Service\WizardManager;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Message\ProcessSubmission;

#[CoversClass(WizardManager::class)]
final class WizardManagerTest extends TestCase
{
    public function testPaymentFailureSavesFailedSubmissionAndPropagatesItsReference(): void
    {
        $creator = $this->createStub(WizardSubmissionCreatorInterface::class);
        $initiator = $this->createStub(WizardPaymentInitiatorInterface::class);
        $repository = $this->createMock(WizardSubmissionRepositoryInterface::class);
        $events = $this->createMock(EventBusInterface::class);
        $bus = $this->createMock(MessageBusInterface::class);
        $wizard = new \Yiggle\FormWizardBundle\Domain\Entity\WizardForm('wizard');
        $submission = new \Yiggle\FormWizardBundle\Domain\Entity\WizardSubmission('submission');
        $submission->setForm($wizard);
        $creator->method('create')->willReturn([
            'submission' => $submission,
            'noPaymentRequired' => false,
        ]);
        $failure = new \RuntimeException('Provider unavailable.');
        $initiator->method('startPayment')->willThrowException($failure);
        $repository->expects(self::once())->method('save')->with($submission);
        $bus->expects(self::never())->method('dispatch');
        $events->expects(self::once())->method('dispatch')->with(self::isInstanceOf(\Yiggle\FormWizardBundle\Application\Event\WizardPaymentFailedEvent::class));
        $manager = new WizardManager($creator, $initiator, $repository, $bus, $events);

        try {
            $manager->complete($wizard, new WizardFlowData(), 'EUR');
            self::fail('Expected payment initiation to fail.');
        } catch (\Yiggle\FormWizardBundle\Application\Service\PaymentInitiationFailed $exception) {
            self::assertSame('submission', $exception->submissionUuid);
            self::assertSame($failure, $exception->getPrevious());
            self::assertSame(\Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus::Failed, $submission->getStatus());
        }
    }

    public function testCompletionWithoutPaymentDispatchesEventAndMessage(): void
    {
        $submissionCreator = $this->createMock(WizardSubmissionCreatorInterface::class);
        $paymentInitiator = $this->createMock(WizardPaymentInitiatorInterface::class);
        $repository = $this->createStub(WizardSubmissionRepositoryInterface::class);

        $bus = $this->createMock(MessageBusInterface::class);
        $events = $this->createMock(EventBusInterface::class);

        $wizard = $this->createStub(WizardFormInterface::class);
        $submission = $this->createStub(WizardSubmissionInterface::class);

        $submission->method('getUuid')->willReturn('sub-123');

        $data = new WizardFlowData();
        $data->steps = [];

        $submissionCreator
            ->expects(self::once())
            ->method('create')
            ->willReturn([
                'submission' => $submission,
                'noPaymentRequired' => true,
            ]);

        $paymentInitiator
            ->expects(self::never())
            ->method('startPayment');

        $events
            ->expects(self::once())
            ->method('dispatch')
            ->with(self::callback(
                static fn ($event): bool =>
                    $event instanceof WizardSubmissionCompletedEvent
                    && $event->wizard === $wizard
                    && $event->submission === $submission
            ));

        $bus
            ->expects(self::once())
            ->method('dispatch')
            ->with(self::callback(
                static fn ($message): bool =>
                    $message instanceof ProcessSubmission
                    && $message->submissionUuid === 'sub-123'
            ))
            ->willReturn(new Envelope(new ProcessSubmission('sub-123')));

        $manager = new WizardManager(
            $submissionCreator,
            $paymentInitiator,
            $repository,
            $bus,
            $events
        );

        $result = $manager->complete($wizard, $data, 'EUR');

        self::assertNull($result);
    }
}
