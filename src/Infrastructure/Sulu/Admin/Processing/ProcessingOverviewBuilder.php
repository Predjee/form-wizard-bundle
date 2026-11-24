<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Processing;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Application\Mail\LifecycleMailTypeRegistry;
use Yiggle\FormWizardBundle\Application\MessageHandler\ProcessSubmissionHandler;
use Yiggle\FormWizardBundle\Application\Monitoring\ProcessingHealth;
use Yiggle\FormWizardBundle\Application\Monitoring\ProcessingSnapshot;
use Yiggle\FormWizardBundle\Application\Monitoring\Signal;
use Yiggle\FormWizardBundle\Application\Service\CommerceFeature;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\FormWizardBundle\Domain\Submission\SubmissionStatus;
use Yiggle\FormWizardBundle\Infrastructure\Messenger\MessageQueueInspector;
use Yiggle\FormWizardBundle\Infrastructure\Messenger\WorkerHeartbeat;
use Yiggle\FormWizardBundle\Infrastructure\Persistence\Doctrine\Repository\WizardSubmissionRepository;

/**
 * Collects the figures of the processing dashboard. Labels are translated by the admin, so this returns keys and numbers only.
 *
 * @internal
 *
 * @phpstan-type Throughput array{period: string, registrations: int, paid?: int, unpaid?: int, open?: int, mails: array<string, int>}
 */
final readonly class ProcessingOverviewBuilder
{
    public function __construct(
        private MessageQueueInspector $queue,
        private WorkerHeartbeat $heartbeat,
        private WizardSubmissionRepository $submissions,
        private ProcessingHealth $health,
        private LifecycleMailTypeRegistry $mailTypes,
        private CommerceFeature $commerce,
        #[Autowire(param: 'yiggle_form_wizard.processing.queue_transport')]
        private string $queueTransport,
        #[Autowire(param: 'yiggle_form_wizard.processing.failure_transport')]
        private string $failureTransport,
        private ?SubmissionPaymentRepositoryInterface $payments = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(\DateTimeImmutable $now): array
    {
        $signals = $this->health->evaluate($this->snapshot($now));
        if (! $this->commerce->isEnabled()) {
            $signals = array_values(array_filter($signals, static fn (Signal $signal): bool => $signal->key !== ProcessingHealth::OPEN_PAYMENTS));
        }

        return [
            'status' => $this->health->overall($signals)->value,
            'checkedAt' => $now->format(\DATE_ATOM),
            'transports' => [
                'queue' => $this->queueTransport,
                'failure' => $this->failureTransport,
            ],
            'thresholds' => [
                'workerMinutes' => intdiv(ProcessingHealth::WORKER_STALE_AFTER_SECONDS, 60),
                'unconfirmedMinutes' => ProcessingHealth::UNCONFIRMED_AFTER_MINUTES,
                'openPaymentMinutes' => ProcessingHealth::OPEN_PAYMENT_AFTER_MINUTES,
                'openPaymentDays' => ProcessingHealth::OPEN_PAYMENT_WINDOW_DAYS,
            ],
            'signals' => array_map(static fn (Signal $signal): array => [
                'key' => $signal->key,
                'status' => $signal->status->value,
                'count' => $signal->count,
                'at' => $signal->at?->format(\DATE_ATOM),
            ], $signals),
            'throughput' => [
                $this->throughput('day', $now->modify('-1 day')),
                $this->throughput('week', $now->modify('-7 days')),
            ],
        ];
    }

    public function snapshot(\DateTimeImmutable $now): ProcessingSnapshot
    {
        return new ProcessingSnapshot(
            $now,
            $this->queue->queuedCount(),
            $this->queue->failedCount(),
            $this->heartbeat->lastSeen(),
            $this->submissions->countUnconfirmed(ProcessSubmissionHandler::TYPE, self::unconfirmedBefore($now)),
            ! $this->commerce->isEnabled() || $this->payments === null ? 0 : $this->payments->countOpen(
                $now->modify(\sprintf('-%d days', ProcessingHealth::OPEN_PAYMENT_WINDOW_DAYS)),
                $now->modify(\sprintf('-%d minutes', ProcessingHealth::OPEN_PAYMENT_AFTER_MINUTES)),
            ),
        );
    }

    public static function unconfirmedBefore(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->modify(\sprintf('-%d minutes', ProcessingHealth::UNCONFIRMED_AFTER_MINUTES));
    }

    /**
     * @return Throughput
     */
    private function throughput(string $period, \DateTimeImmutable $since): array
    {
        $statuses = $this->submissions->countsByStatusSince($since);
        $sent = $this->submissions->sentNotificationCountsSince($since);

        $mails = [
            ProcessSubmissionHandler::TYPE => $sent[ProcessSubmissionHandler::TYPE] ?? 0,
        ];
        foreach (array_keys($this->mailTypes->all()) as $key) {
            $mails[$key] = $sent[$key] ?? 0;
        }

        $throughput = [
            'period' => $period,
            'registrations' => array_sum($statuses),
            'mails' => $mails,
        ];
        if (! $this->commerce->isEnabled()) {
            return $throughput;
        }

        return $throughput + [
            'paid' => $statuses[SubmissionStatus::Completed->value] ?? 0,
            'unpaid' => $statuses[SubmissionStatus::Cancelled->value] ?? 0,
            'open' => $statuses[SubmissionStatus::AwaitingPayment->value] ?? 0,
        ];
    }
}
