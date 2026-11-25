<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Processing;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;

final class FakeReceiver implements ListableReceiverInterface, MessageCountAwareInterface
{
    /**
     * @var list<string>
     */
    public array $rejected = [];

    /**
     * @param list<Envelope> $envelopes
     */
    public function __construct(
        private readonly array $envelopes,
        private readonly int|\Throwable|null $count = null,
    ) {
    }

    public function get(): iterable
    {
        return [];
    }

    public function ack(Envelope $envelope): void
    {
    }

    public function reject(Envelope $envelope): void
    {
        $this->rejected[] = (string) $envelope->last(TransportMessageIdStamp::class)?->getId();
    }

    public function all(?int $limit = null): iterable
    {
        if ($this->count instanceof \Throwable) {
            throw $this->count;
        }

        return \array_slice($this->envelopes, 0, $limit);
    }

    public function find(mixed $id): ?Envelope
    {
        foreach ($this->envelopes as $envelope) {
            if ((string) $envelope->last(TransportMessageIdStamp::class)?->getId() === (string) $id) {
                return $envelope;
            }
        }

        return null;
    }

    public function getMessageCount(): int
    {
        if ($this->count instanceof \Throwable) {
            throw $this->count;
        }

        return $this->count ?? \count($this->envelopes);
    }
}
