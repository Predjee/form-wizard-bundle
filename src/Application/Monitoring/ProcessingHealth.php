<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Monitoring;

/**
 * Turns a snapshot into signals. The thresholds assume a consumer that runs at least every few minutes (e.g. cron).
 */
final readonly class ProcessingHealth
{
    public const string QUEUE = 'queue';

    public const string WORKER = 'worker';

    public const string FAILED = 'failed';

    public const string UNCONFIRMED = 'unconfirmed';

    public const string OPEN_PAYMENTS = 'open_payments';

    public const int WORKER_STALE_AFTER_SECONDS = 300;

    /**
     * Confirmations younger than this are still on their way through the queue.
     */
    public const int UNCONFIRMED_AFTER_MINUTES = 15;

    /**
     * Mollie expires most unpaid payments within an hour and reports it by webhook.
     */
    public const int OPEN_PAYMENT_AFTER_MINUTES = 60;

    public const int OPEN_PAYMENT_WINDOW_DAYS = 7;

    /**
     * @return list<Signal>
     */
    public function evaluate(ProcessingSnapshot $snapshot): array
    {
        $workerStale = $this->isWorkerStale($snapshot);

        return [
            new Signal(self::QUEUE, $this->queueStatus($snapshot->queued, $workerStale), $snapshot->queued),
            new Signal(self::WORKER, $this->workerStatus($snapshot, $workerStale), null, $snapshot->workerSeenAt),
            new Signal(self::FAILED, $this->countStatus($snapshot->failed, SignalStatus::Error), $snapshot->failed),
            new Signal(self::UNCONFIRMED, $this->countStatus($snapshot->unconfirmed, SignalStatus::Warning), $snapshot->unconfirmed),
            new Signal(self::OPEN_PAYMENTS, $this->countStatus($snapshot->openPayments, SignalStatus::Warning), $snapshot->openPayments),
        ];
    }

    /**
     * @param list<Signal> $signals
     */
    public function overall(array $signals): SignalStatus
    {
        $worst = SignalStatus::Ok;
        foreach ($signals as $signal) {
            if ($signal->status->severity() > $worst->severity()) {
                $worst = $signal->status;
            }
        }

        return $worst;
    }

    private function isWorkerStale(ProcessingSnapshot $snapshot): bool
    {
        return $snapshot->workerSeenAt === null
            || $snapshot->now->getTimestamp() - $snapshot->workerSeenAt->getTimestamp() > self::WORKER_STALE_AFTER_SECONDS;
    }

    private function queueStatus(?int $queued, bool $workerStale): SignalStatus
    {
        return match (true) {
            $queued === null => SignalStatus::Unknown,
            $queued > 0 && $workerStale => SignalStatus::Error,
            default => SignalStatus::Ok,
        };
    }

    // A heartbeat is lost on every cache clear (e.g. a deploy), so a missing one only alarms when work is waiting.
    private function workerStatus(ProcessingSnapshot $snapshot, bool $workerStale): SignalStatus
    {
        return match (true) {
            ! $workerStale => SignalStatus::Ok,
            ($snapshot->queued ?? 0) > 0 => SignalStatus::Error,
            $snapshot->workerSeenAt === null => SignalStatus::Unknown,
            default => SignalStatus::Warning,
        };
    }

    private function countStatus(?int $count, SignalStatus $whenAboveZero): SignalStatus
    {
        return match (true) {
            $count === null => SignalStatus::Unknown,
            $count > 0 => $whenAboveZero,
            default => SignalStatus::Ok,
        };
    }
}
