<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Processing\Infrastructure\Check;

use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;
use Yiggle\FormWizardBundle\Mail\Application\Message\SendStatusMail;
use Yiggle\FormWizardBundle\Processing\Application\Monitoring\ProcessingHealth;
use Yiggle\FormWizardBundle\Processing\Application\Queue\MessageQueueInterface;
use Yiggle\FormWizardBundle\Processing\Application\Queue\WorkerHeartbeatInterface;
use Yiggle\FormWizardBundle\Shared\Application\Check\CheckResult;
use Yiggle\FormWizardBundle\Shared\Application\Check\SetupCheckInterface;
use Yiggle\FormWizardBundle\Shared\Infrastructure\Symfony\DependencyInjection\Compiler\SetupCheckFactsPass;
use Yiggle\FormWizardBundle\Submission\Application\Message\ProcessSubmission;
use Yiggle\FormWizardBundle\Webhook\Application\Message\SendWebhook;

/**
 * The bundle messages are routed to the queue transport, both transports exist and can be read, and a consumer
 * processes the queue.
 *
 * @internal
 */
final readonly class MessengerCheck implements SetupCheckInterface
{
    /**
     * Messages that must not run inside the web request (mails, webhooks and their retries).
     */
    private const array MESSAGES = [ProcessSubmission::class, SendStatusMail::class, SendWebhook::class];

    private const string TRANSPORT_PREFIX = 'messenger.transport.';

    /**
     * @param array<string, list<string>> $routing message class or wildcard => sender names
     */
    public function __construct(
        #[Autowire(service: 'messenger.receiver_locator')]
        private ContainerInterface $receivers,
        private MessageQueueInterface $queue,
        private WorkerHeartbeatInterface $heartbeat,
        #[Autowire(param: SetupCheckFactsPass::MESSENGER_ROUTING)]
        private array $routing,
        #[Autowire(param: 'yiggle_form_wizard.processing.queue_transport')]
        private string $queueTransport,
        #[Autowire(param: 'yiggle_form_wizard.processing.failure_transport')]
        private string $failureTransport,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    #[\Override]
    public function check(): array
    {
        return [$this->transports(), $this->routingResult(), $this->consumer()];
    }

    private function transports(): CheckResult
    {
        $label = 'Messenger transports';
        $missing = array_values(array_filter(
            [$this->queueTransport, $this->failureTransport],
            fn (string $name): bool => ! $this->receivers->has($name),
        ));
        if ($missing !== []) {
            return CheckResult::error($label, \sprintf('Transport(s) "%s" not found; define them in framework.messenger.transports or set yiggle_form_wizard.processing.queue_transport / failure_transport.', implode('", "', $missing)));
        }

        foreach ([$this->queueTransport, $this->failureTransport] as $name) {
            $receiver = $this->receivers->get($name);
            if (! $receiver instanceof MessageCountAwareInterface) {
                continue;
            }

            try {
                $receiver->getMessageCount();
            } catch (\Throwable $exception) {
                // A Doctrine transport with auto_setup=0 (the Sulu skeleton default) has no table yet.
                return CheckResult::error($label, \sprintf('Transport "%s" cannot be read (%s); run bin/console messenger:setup-transports.', $name, $exception->getMessage()));
            }
        }

        return CheckResult::ok($label, \sprintf('Queue "%s" and failure transport "%s" exist.', $this->queueTransport, $this->failureTransport));
    }

    private function routingResult(): CheckResult
    {
        $label = 'Messenger routing';
        $wrong = [];
        foreach (self::MESSAGES as $message) {
            $senders = $this->sendersOf($message);
            if (! \in_array($this->queueTransport, $senders, true)) {
                $wrong[] = \sprintf('%s (%s)', $message, $senders === [] ? 'handled synchronously' : 'routed to ' . implode(', ', $senders));
            }
        }

        if ($wrong !== []) {
            return CheckResult::error($label, \sprintf('Not routed to "%s": %s. Add them to framework.messenger.routing.', $this->queueTransport, implode('; ', $wrong)));
        }

        return CheckResult::ok($label, \sprintf('All %d bundle messages are routed to "%s".', \count(self::MESSAGES), $this->queueTransport));
    }

    private function consumer(): CheckResult
    {
        $label = 'Messenger consumer';
        $fix = \sprintf('Run bin/console messenger:consume %s from a cron job or a process manager.', $this->queueTransport);
        $lastSeen = $this->heartbeat->lastSeen();
        $queued = $this->queue->queuedCount();
        $stale = $lastSeen === null
            || $this->clock->now()->getTimestamp() - $lastSeen->getTimestamp() > ProcessingHealth::WORKER_STALE_AFTER_SECONDS;

        if (! $stale) {
            return CheckResult::ok($label, \sprintf('Last seen %s.', $lastSeen->format(\DATE_ATOM)));
        }

        if (($queued ?? 0) > 0) {
            return CheckResult::error($label, \sprintf('%d message(s) waiting and no consumer seen recently. %s', $queued, $fix));
        }

        // The heartbeat lives in the cache, so a deploy or cache clear forgets it.
        return CheckResult::warning($label, ($lastSeen === null ? 'No consumer seen since the last cache clear. ' : \sprintf('No consumer seen since %s. ', $lastSeen->format(\DATE_ATOM))) . $fix);
    }

    /**
     * Resolves the routing the way Messenger does: class, parents, interfaces, namespace wildcards, then "*".
     *
     * @param class-string $message
     * @return list<string>
     */
    private function sendersOf(string $message): array
    {
        $types = [$message, ...array_values(class_parents($message) ?: []), ...array_values(class_implements($message) ?: [])];
        for ($namespace = $message; ($pos = strrpos($namespace, '\\')) !== false;) {
            $namespace = substr($namespace, 0, $pos);
            $types[] = $namespace . '\\*';
        }
        $types[] = '*';

        $senders = [];
        foreach ($types as $type) {
            foreach ($this->routing[$type] ?? [] as $sender) {
                $senders[] = str_starts_with($sender, self::TRANSPORT_PREFIX) ? substr($sender, \strlen(self::TRANSPORT_PREFIX)) : $sender;
            }
        }

        return array_values(array_unique($senders));
    }
}
