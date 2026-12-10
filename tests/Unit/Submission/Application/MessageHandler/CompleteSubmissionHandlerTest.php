<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Application\MessageHandler;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\Completion\CompletionGateInterface;
use Yiggle\Hive\Submission\Application\Flow\SubmissionCreatorInterface;
use Yiggle\Hive\Submission\Application\Flow\SubmissionFlowData;
use Yiggle\Hive\Submission\Application\Message\CompleteSubmission;
use Yiggle\Hive\Submission\Application\Message\ProcessSubmission;
use Yiggle\Hive\Submission\Application\MessageHandler\CompleteSubmissionHandler;
use Yiggle\Hive\Submission\Domain\Event\SubmissionCompletedEvent;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

#[CoversClass(CompleteSubmissionHandler::class)]
final class CompleteSubmissionHandlerTest extends TestCase
{
    public function testHeldSubmissionIsStartedByTheGateWithoutCompleting(): void
    {
        $creator = $this->createStub(SubmissionCreatorInterface::class);
        $gate = $this->createMock(CompletionGateInterface::class);
        $events = $this->createMock(EventDispatcherInterface::class);
        $bus = $this->createMock(MessageBusInterface::class);
        $wizard = new \Yiggle\Hive\Form\Domain\Model\Form('wizard');
        $submission = new \Yiggle\Hive\Submission\Domain\Model\Submission('submission');
        $submission->setForm($wizard);
        $creator->method('create')->willReturn([
            'submission' => $submission,
            'held' => true,
        ]);
        $gate->expects(self::once())->method('start')->with($wizard, $submission)->willReturn('https://pay.example/checkout');
        $bus->expects(self::never())->method('dispatch');
        $events->expects(self::never())->method('dispatch');
        $handler = new CompleteSubmissionHandler($creator, $gate, $bus, $events);

        $result = $handler(new CompleteSubmission($wizard, new SubmissionFlowData(), 'EUR'));

        self::assertSame('https://pay.example/checkout', $result->redirectUrl);
        self::assertTrue($result->requiresRedirect());
    }

    public function testSubmissionThatIsNotHeldCompletesDirectly(): void
    {
        $submissionCreator = $this->createMock(SubmissionCreatorInterface::class);
        $gate = $this->createMock(CompletionGateInterface::class);
        $bus = $this->createMock(MessageBusInterface::class);
        $events = $this->createMock(EventDispatcherInterface::class);

        $wizard = $this->createStub(FormInterface::class);
        $submission = $this->createStub(SubmissionInterface::class);

        $submission->method('getUuid')->willReturn('sub-123');

        $data = new SubmissionFlowData();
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
                    $event instanceof SubmissionCompletedEvent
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

        $handler = new CompleteSubmissionHandler(
            $submissionCreator,
            $gate,
            $bus,
            $events
        );

        $result = $handler(new CompleteSubmission($wizard, $data, 'EUR'));

        self::assertNull($result->redirectUrl);
        self::assertFalse($result->requiresRedirect());
    }
}
