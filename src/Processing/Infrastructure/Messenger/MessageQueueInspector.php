<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Processing\Infrastructure\Messenger;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;
use Yiggle\FormWizardBundle\Mail\Application\Message\SendStatusMail;
use Yiggle\FormWizardBundle\Processing\Application\Queue\FailedMessage;
use Yiggle\FormWizardBundle\Processing\Application\Queue\MessageQueueInterface;
use Yiggle\FormWizardBundle\Submission\Application\Message\ProcessSubmission;

/**
 * Reads the queue and failure transports through the Messenger interfaces, so it works with any transport that supports them.
 *
 * @internal
 */
final readonly class MessageQueueInspector implements MessageQueueInterface
{
    public function __construct(
        #[Autowire(service: 'messenger.receiver_locator')]
        private ContainerInterface $receivers,
        private MessageBusInterface $bus,
        #[Autowire(param: 'yiggle_form_wizard.processing.queue_transport')]
        private string $queueTransport,
        #[Autowire(param: 'yiggle_form_wizard.processing.failure_transport')]
        private string $failureTransport,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    #[\Override]
    public function queuedCount(): ?int
    {
        return $this->count($this->queueTransport);
    }

    #[\Override]
    public function failedCount(): ?int
    {
        return $this->count($this->failureTransport);
    }

    /**
     * @return list<FailedMessage>|null null when the failure transport cannot be listed
     */
    #[\Override]
    public function failedMessages(int $limit): ?array
    {
        $receiver = $this->receiver($this->failureTransport);
        if (! $receiver instanceof ListableReceiverInterface) {
            return null;
        }

        try {
            $messages = [];
            foreach ($receiver->all($limit) as $envelope) {
                $message = $this->describe($envelope);
                if ($message !== null) {
                    $messages[] = $message;
                }
            }

            return $messages;
        } catch (\Throwable $exception) {
            $this->logger->warning('Form wizard: could not list failed messages.', [
                'exception' => $exception,
            ]);

            return null;
        }
    }

    /**
     * Dispatches the message again as a new one and only then removes it, so it is never lost; a duplicate is harmless
     * because every mail is logged once per submission and type.
     */
    #[\Override]
    public function retry(string $id): bool
    {
        [$receiver, $envelope] = $this->findFailed($id);
        if ($receiver === null || $envelope === null) {
            return false;
        }

        $this->bus->dispatch($envelope->getMessage());
        $receiver->reject($envelope);

        return true;
    }

    #[\Override]
    public function remove(string $id): bool
    {
        [$receiver, $envelope] = $this->findFailed($id);
        if ($receiver === null || $envelope === null) {
            return false;
        }

        $receiver->reject($envelope);

        return true;
    }

    /**
     * @return array{ListableReceiverInterface, Envelope}|array{null, null}
     */
    private function findFailed(string $id): array
    {
        $receiver = $this->receiver($this->failureTransport);
        if (! $receiver instanceof ListableReceiverInterface) {
            return [null, null];
        }

        $envelope = $receiver->find($id);

        return $envelope instanceof Envelope ? [$receiver, $envelope] : [null, null];
    }

    private function describe(Envelope $envelope): ?FailedMessage
    {
        $id = $envelope->last(TransportMessageIdStamp::class)?->getId();
        if ($id === null) {
            return null;
        }

        $message = $envelope->getMessage();
        $error = $envelope->last(ErrorDetailsStamp::class);
        // The failure transport adds a stamp with count 0 last, so the highest count is the number of retries.
        $redeliveries = $envelope->all(RedeliveryStamp::class);
        $retries = array_map(static fn (RedeliveryStamp $stamp): int => $stamp->getRetryCount(), $redeliveries);
        $failedAt = $envelope->last(RedeliveryStamp::class)?->getRedeliveredAt();

        return new FailedMessage(
            (string) $id,
            $message::class,
            $message instanceof ProcessSubmission || $message instanceof SendStatusMail ? $message->submissionUuid : null,
            $message instanceof SendStatusMail ? $message->type : null,
            $error?->getExceptionMessage(),
            $error?->getExceptionClass(),
            $failedAt !== null ? \DateTimeImmutable::createFromInterface($failedAt) : null,
            $retries === [] ? 0 : max($retries),
        );
    }

    private function count(string $transport): ?int
    {
        $receiver = $this->receiver($transport);
        if (! $receiver instanceof MessageCountAwareInterface) {
            return null;
        }

        try {
            return $receiver->getMessageCount();
        } catch (\Throwable $exception) {
            $this->logger->warning('Form wizard: could not count messages on transport "{transport}".', [
                'transport' => $transport,
                'exception' => $exception,
            ]);

            return null;
        }
    }

    private function receiver(string $transport): ?ReceiverInterface
    {
        if ($transport === '' || ! $this->receivers->has($transport)) {
            return null;
        }

        $receiver = $this->receivers->get($transport);

        return $receiver instanceof ReceiverInterface ? $receiver : null;
    }
}
