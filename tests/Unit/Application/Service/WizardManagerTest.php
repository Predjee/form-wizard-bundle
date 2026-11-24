<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Application\Service;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\FormWizardBundle\Application\Contract\CompletionGateInterface;
use Yiggle\FormWizardBundle\Application\Contract\WizardSubmissionCreatorInterface;
use Yiggle\FormWizardBundle\Application\Data\WizardFlowData;
use Yiggle\FormWizardBundle\Application\Event\WizardSubmissionCompletedEvent;
use Yiggle\FormWizardBundle\Application\Service\WizardManager;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Message\ProcessSubmission;

#[CoversClass(WizardManager::class)]
final class WizardManagerTest extends TestCase
{
    public function testHeldSubmissionIsStartedByTheGateWithoutCompleting(): void
    {
        $creator = $this->createStub(WizardSubmissionCreatorInterface::class);
        $gate = $this->createMock(CompletionGateInterface::class);
        $events = $this->createMock(EventDispatcherInterface::class);
        $bus = $this->createMock(MessageBusInterface::class);
        $wizard = new \Yiggle\FormWizardBundle\Domain\Entity\WizardForm('wizard');
        $submission = new \Yiggle\FormWizardBundle\Domain\Entity\WizardSubmission('submission');
        $submission->setForm($wizard);
        $creator->method('create')->willReturn([
            'submission' => $submission,
            'held' => true,
        ]);
        $gate->expects(self::once())->method('start')->with($wizard, $submission)->willReturn('https://pay.example/checkout');
        $bus->expects(self::never())->method('dispatch');
        $events->expects(self::never())->method('dispatch');
        $manager = new WizardManager($creator, $gate, $bus, $events);

        self::assertSame('https://pay.example/checkout', $manager->complete($wizard, new WizardFlowData(), 'EUR'));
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

        $manager = new WizardManager(
            $submissionCreator,
            $gate,
            $bus,
            $events
        );

        $result = $manager->complete($wizard, $data, 'EUR');

        self::assertNull($result);
    }
}
