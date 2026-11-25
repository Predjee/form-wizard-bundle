<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Processing\Infrastructure\Messenger;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Yiggle\FormWizardBundle\Mail\Application\Message\SendStatusMail;
use Yiggle\FormWizardBundle\Processing\Infrastructure\Messenger\MessageQueueInspector;
use Yiggle\FormWizardBundle\Submission\Application\Message\ProcessSubmission;
use Yiggle\FormWizardBundle\Tests\Support\Processing\FakeReceiver;
use Yiggle\FormWizardBundle\Tests\Support\Shared\RecordingBus;

final class MessageQueueInspectorTest extends TestCase
{
    public function testCountsBothTransports(): void
    {
        $inspector = $this->inspector(new FakeReceiver([], 4), new FakeReceiver([$this->failedEnvelope()]));

        self::assertSame(4, $inspector->queuedCount());
        self::assertSame(1, $inspector->failedCount());
    }

    public function testMissingOrBrokenTransportGivesNull(): void
    {
        $inspector = new MessageQueueInspector(new ServiceLocator([
            'async' => static fn (): FakeReceiver => new FakeReceiver([], new \RuntimeException('Database down')),
        ]), new RecordingBus(), 'async', 'failed');

        self::assertNull($inspector->queuedCount());
        self::assertNull($inspector->failedCount());
        self::assertNull($inspector->failedMessages(10));
    }

    public function testDescribesFailedMessages(): void
    {
        $inspector = $this->inspector(new FakeReceiver([]), new FakeReceiver([
            $this->failedEnvelope(),
            new Envelope(new SendStatusMail('sub-2', 'payment_reminder'), [new TransportMessageIdStamp(8)]),
        ]));

        $messages = $inspector->failedMessages(10);

        self::assertNotNull($messages);
        self::assertCount(2, $messages);
        self::assertSame('7', $messages[0]->id);
        self::assertSame(ProcessSubmission::class, $messages[0]->messageClass);
        self::assertSame('sub-1', $messages[0]->submissionUuid);
        self::assertSame('Connection refused', $messages[0]->error);
        self::assertSame(\RuntimeException::class, $messages[0]->errorClass);
        self::assertSame(5, $messages[0]->retries);
        self::assertSame('2026-11-23 10:00', $messages[0]->failedAt?->format('Y-m-d H:i'));
        self::assertSame('payment_reminder', $messages[1]->mailType);
        self::assertSame(0, $messages[1]->retries);
    }

    public function testRetryDispatchesTheMessageAgainBeforeRemovingIt(): void
    {
        $failed = new FakeReceiver([$this->failedEnvelope()]);
        $bus = new RecordingBus();
        $inspector = new MessageQueueInspector(new ServiceLocator([
            'failed' => static fn (): FakeReceiver => $failed,
        ]), $bus, 'async', 'failed');

        self::assertTrue($inspector->retry('7'));
        self::assertCount(1, $bus->dispatched);
        self::assertInstanceOf(ProcessSubmission::class, $bus->dispatched[0]);
        self::assertSame(['7'], $failed->rejected);
        self::assertFalse($inspector->retry('99'));
    }

    public function testRemoveRejectsWithoutDispatching(): void
    {
        $failed = new FakeReceiver([$this->failedEnvelope()]);
        $bus = new RecordingBus();
        $inspector = new MessageQueueInspector(new ServiceLocator([
            'failed' => static fn (): FakeReceiver => $failed,
        ]), $bus, 'async', 'failed');

        self::assertTrue($inspector->remove('7'));
        self::assertSame([], $bus->dispatched);
        self::assertSame(['7'], $failed->rejected);
    }

    private function inspector(FakeReceiver $queue, FakeReceiver $failed): MessageQueueInspector
    {
        return new MessageQueueInspector(new ServiceLocator([
            'async' => static fn (): FakeReceiver => $queue,
            'failed' => static fn (): FakeReceiver => $failed,
        ]), new RecordingBus(), 'async', 'failed');
    }

    private function failedEnvelope(): Envelope
    {
        return new Envelope(new ProcessSubmission('sub-1'), [
            new TransportMessageIdStamp(7),
            new RedeliveryStamp(4, new \DateTimeImmutable('2026-11-23 09:00')),
            new RedeliveryStamp(5, new \DateTimeImmutable('2026-11-23 09:30')),
            ErrorDetailsStamp::create(new \RuntimeException('Connection refused')),
            new RedeliveryStamp(0, new \DateTimeImmutable('2026-11-23 10:00')),
        ]);
    }
}
