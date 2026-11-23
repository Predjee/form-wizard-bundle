<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Application\Monitoring;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Application\Monitoring\ProcessingHealth;
use Yiggle\FormWizardBundle\Application\Monitoring\ProcessingSnapshot;
use Yiggle\FormWizardBundle\Application\Monitoring\Signal;
use Yiggle\FormWizardBundle\Application\Monitoring\SignalStatus;

final class ProcessingHealthTest extends TestCase
{
    private const string NOW = '2026-11-23 12:00:00';

    public function testHealthyProcessingIsOk(): void
    {
        $signals = $this->evaluate(queued: 0, failed: 0, workerSeenAt: '-1 minute');

        self::assertSame([
            ProcessingHealth::QUEUE => SignalStatus::Ok,
            ProcessingHealth::WORKER => SignalStatus::Ok,
            ProcessingHealth::FAILED => SignalStatus::Ok,
            ProcessingHealth::UNCONFIRMED => SignalStatus::Ok,
            ProcessingHealth::OPEN_PAYMENTS => SignalStatus::Ok,
        ], $this->statuses($signals));
        self::assertSame(SignalStatus::Ok, new ProcessingHealth()->overall($signals));
    }

    public function testWaitingMessagesWithoutRecentConsumerAreAnError(): void
    {
        $statuses = $this->statuses($this->evaluate(queued: 3, failed: 0, workerSeenAt: '-10 minutes'));

        self::assertSame(SignalStatus::Error, $statuses[ProcessingHealth::QUEUE]);
        self::assertSame(SignalStatus::Error, $statuses[ProcessingHealth::WORKER]);
    }

    public function testWaitingMessagesWithRunningConsumerAreOk(): void
    {
        $statuses = $this->statuses($this->evaluate(queued: 3, failed: 0, workerSeenAt: '-30 seconds'));

        self::assertSame(SignalStatus::Ok, $statuses[ProcessingHealth::QUEUE]);
        self::assertSame(SignalStatus::Ok, $statuses[ProcessingHealth::WORKER]);
    }

    /**
     * @return iterable<string, array{?string, SignalStatus}>
     */
    public static function idleWorkerProvider(): iterable
    {
        yield 'never seen, e.g. right after a deploy' => [null, SignalStatus::Unknown];
        yield 'silent for too long' => ['-10 minutes', SignalStatus::Warning];
    }

    #[DataProvider('idleWorkerProvider')]
    public function testIdleWorkerWithEmptyQueue(?string $workerSeenAt, SignalStatus $expected): void
    {
        $statuses = $this->statuses($this->evaluate(queued: 0, failed: 0, workerSeenAt: $workerSeenAt));

        self::assertSame($expected, $statuses[ProcessingHealth::WORKER]);
        self::assertSame(SignalStatus::Ok, $statuses[ProcessingHealth::QUEUE]);
    }

    public function testFailedMessagesAreAnErrorAndMissingConfirmationsAndOpenPaymentsAWarning(): void
    {
        $signals = $this->evaluate(queued: 0, failed: 2, workerSeenAt: '-1 minute', unconfirmed: 1, openPayments: 4);
        $statuses = $this->statuses($signals);

        self::assertSame(SignalStatus::Error, $statuses[ProcessingHealth::FAILED]);
        self::assertSame(SignalStatus::Warning, $statuses[ProcessingHealth::UNCONFIRMED]);
        self::assertSame(SignalStatus::Warning, $statuses[ProcessingHealth::OPEN_PAYMENTS]);
        self::assertSame(SignalStatus::Error, new ProcessingHealth()->overall($signals));
    }

    public function testUnreadableTransportsAreUnknown(): void
    {
        $signals = $this->evaluate(queued: null, failed: null, workerSeenAt: '-1 minute');
        $statuses = $this->statuses($signals);

        self::assertSame(SignalStatus::Unknown, $statuses[ProcessingHealth::QUEUE]);
        self::assertSame(SignalStatus::Unknown, $statuses[ProcessingHealth::FAILED]);
        self::assertSame(SignalStatus::Unknown, new ProcessingHealth()->overall($signals));
    }

    /**
     * @return list<Signal>
     */
    private function evaluate(?int $queued, ?int $failed, ?string $workerSeenAt, int $unconfirmed = 0, int $openPayments = 0): array
    {
        $now = new \DateTimeImmutable(self::NOW);

        return new ProcessingHealth()->evaluate(new ProcessingSnapshot(
            $now,
            $queued,
            $failed,
            $workerSeenAt !== null ? $now->modify($workerSeenAt) : null,
            $unconfirmed,
            $openPayments,
        ));
    }

    /**
     * @param list<Signal> $signals
     * @return array<string, SignalStatus>
     */
    private function statuses(array $signals): array
    {
        $statuses = [];
        foreach ($signals as $signal) {
            $statuses[$signal->key] = $signal->status;
        }

        return $statuses;
    }
}
