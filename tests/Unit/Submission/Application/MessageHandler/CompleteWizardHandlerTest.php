<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\Application\MessageHandler;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Completion\CompletionGateInterface;
use Yiggle\FormWizardBundle\Submission\Application\Event\WizardSubmissionCompletedEvent;
use Yiggle\FormWizardBundle\Submission\Application\Flow\WizardFlowData;
use Yiggle\FormWizardBundle\Submission\Application\Flow\WizardSubmissionCreatorInterface;
use Yiggle\FormWizardBundle\Submission\Application\Message\CompleteWizard;
use Yiggle\FormWizardBundle\Submission\Application\Message\ProcessSubmission;
use Yiggle\FormWizardBundle\Submission\Application\MessageHandler\CompleteWizardHandler;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

#[CoversClass(CompleteWizardHandler::class)]
final class CompleteWizardHandlerTest extends TestCase
{
    public function testHeldSubmissionIsStartedByTheGateWithoutCompleting(): void
    {
        $creator = $this->createStub(WizardSubmissionCreatorInterface::class);
        $gate = $this->createMock(CompletionGateInterface::class);
        $events = $this->createMock(EventDispatcherInterface::class);
        $bus = $this->createMock(MessageBusInterface::class);
        $wizard = new \Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm('wizard');
        $submission = new \Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission('submission');
        $submission->setForm($wizard);
        $creator->method('create')->willReturn([
            'submission' => $submission,
            'held' => true,
        ]);
        $gate->expects(self::once())->method('start')->with($wizard, $submission)->willReturn('https://pay.example/checkout');
        $bus->expects(self::never())->method('dispatch');
        $events->expects(self::never())->method('dispatch');
        $handler = new CompleteWizardHandler($creator, $gate, $bus, $events);

        $result = $handler(new CompleteWizard($wizard, new WizardFlowData(), 'EUR'));

        self::assertSame('https://pay.example/checkout', $result->redirectUrl);
        self::assertTrue($result->requiresRedirect());
    }

    public function testSubmissionThatIsNotHeldCompletesDirectly(): void
    {
        $submissionCreator = $this->createMock(WizardSubmissionCreatorInterface::class);
        $gate = $this->createMock(CompletionGateInterface::class);
        $bus = $this->createMock(MessageBusInterface::class);
        $events = $this->createMock(EventDispatcherInterface::class);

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
                'held' => false,
            ]);

        $gate
            ->expects(self::never())
            ->method('start');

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

        $handler = new CompleteWizardHandler(
            $submissionCreator,
            $gate,
            $bus,
            $events
        );

        $result = $handler(new CompleteWizard($wizard, $data, 'EUR'));

        self::assertNull($result->redirectUrl);
        self::assertFalse($result->requiresRedirect());
    }
}
