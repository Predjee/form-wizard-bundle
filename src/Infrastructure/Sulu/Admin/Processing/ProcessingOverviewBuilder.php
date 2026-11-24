<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Processing;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Yiggle\FormWizardBundle\Application\Monitoring\ProcessingHealth;
use Yiggle\FormWizardBundle\Application\Monitoring\ProcessingSignalProviderInterface;
use Yiggle\FormWizardBundle\Application\Monitoring\ProcessingSnapshot;
use Yiggle\FormWizardBundle\Application\Monitoring\Signal;
use Yiggle\FormWizardBundle\Application\Service\CommerceFeature;
use Yiggle\FormWizardBundle\Infrastructure\Messenger\MessageQueueInspector;
use Yiggle\FormWizardBundle\Infrastructure\Messenger\WorkerHeartbeat;
use Yiggle\FormWizardBundle\Mail\Application\MessageHandler\SendConfirmationMailsHandler;
use Yiggle\FormWizardBundle\Mail\Application\Type\LifecycleMailTypeRegistry;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine\WizardSubmissionRepository;

/**
 * Collects the figures of the processing dashboard. Labels are translated by the admin, so this returns keys and numbers only.
 *
 * @internal
 *
 * @phpstan-type Throughput array{period: string, registrations: int, paid?: int, unpaid?: int, open?: int, mails: array<string, int>}
 */
final readonly class ProcessingOverviewBuilder
{
    /**
     * @param iterable<ProcessingSignalProviderInterface> $signalProviders
     */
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
        #[AutowireIterator(ProcessingSignalProviderInterface::TAG)]
        private iterable $signalProviders = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(\DateTimeImmutable $now): array
    {
        $signals = $this->health->evaluate($this->snapshot($now));
        $thresholds = [
            'workerMinutes' => intdiv(ProcessingHealth::WORKER_STALE_AFTER_SECONDS, 60),
            'unconfirmedMinutes' => ProcessingHealth::UNCONFIRMED_AFTER_MINUTES,
        ];
        foreach ($this->signalProviders as $provider) {
            array_push($signals, ...$provider->signals($now));
            $thresholds = [...$thresholds, ...$provider->thresholds()];
        }

        return [
            'status' => $this->health->overall($signals)->value,
            'checkedAt' => $now->format(\DATE_ATOM),
            'transports' => [
                'queue' => $this->queueTransport,
                'failure' => $this->failureTransport,
            ],
            'thresholds' => $thresholds,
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
            $this->submissions->countUnconfirmed(SendConfirmationMailsHandler::TYPE, self::unconfirmedBefore($now)),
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
        $sent = $this->submissions->sentMailCountsSince($since);

        $mails = [
            SendConfirmationMailsHandler::TYPE => $sent[SendConfirmationMailsHandler::TYPE] ?? 0,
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
