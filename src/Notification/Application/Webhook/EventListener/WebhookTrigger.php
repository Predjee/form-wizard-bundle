<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Webhook\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Webhook\WebhookEvent;
use Yiggle\Hive\Notification\Application\Webhook\Message\SendWebhook;
use Yiggle\Hive\Submission\Domain\Event\SubmissionCancelledEvent;
use Yiggle\Hive\Submission\Domain\Event\SubmissionCompletedEvent;
use Yiggle\Hive\Submission\Domain\Event\SubmissionCreatedEvent;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Queues one message per webhook, so a slow or failing receiver never delays the visitor or another webhook.
 *
 * @internal
 */
final readonly class WebhookTrigger
{
    public function __construct(
        private MessageBusInterface $bus,
    ) {
    }

    #[AsEventListener]
    public function onCreated(SubmissionCreatedEvent $event): void
    {
        $this->queue($event->form, $event->submission, WebhookEvent::Created);
    }

    #[AsEventListener]
    public function onCompleted(SubmissionCompletedEvent $event): void
    {
        $this->queue($event->form, $event->submission, WebhookEvent::Completed);
    }

    #[AsEventListener]
    public function onCancelled(SubmissionCancelledEvent $event): void
    {
        $this->queue($event->form, $event->submission, WebhookEvent::Cancelled);
    }

    /**
     * Queues the event for every webhook of the form that listens to it; other contexts call this for their events.
     *
     * @param string|null $occurrence tells repeated events of one submission apart, such as the second refund
     */
    public function queue(FormInterface $form, SubmissionInterface $submission, WebhookEvent $event, ?string $occurrence = null): void
    {
        foreach ($form->getWebhooks() as $webhook) {
            if ($webhook->listensTo($event)) {
                $this->bus->dispatch(new SendWebhook($submission->getUuid(), $webhook->id, $event->value, $occurrence));
            }
        }
    }
}
