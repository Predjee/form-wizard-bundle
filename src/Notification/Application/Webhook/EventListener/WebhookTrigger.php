<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Webhook\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Form\Domain\Webhook\WebhookEvent;
use Yiggle\Hive\Notification\Application\Webhook\Message\SendWebhook;
use Yiggle\Hive\Submission\Domain\Event\WizardSubmissionCompletedEvent;
use Yiggle\Hive\Submission\Domain\Event\WizardSubmissionCreatedEvent;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;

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
    public function onCreated(WizardSubmissionCreatedEvent $event): void
    {
        $this->queue($event->form, $event->submission, WebhookEvent::Created);
    }

    #[AsEventListener]
    public function onCompleted(WizardSubmissionCompletedEvent $event): void
    {
        $this->queue($event->wizard, $event->submission, WebhookEvent::Completed);
    }

    /**
     * Queues the event for every webhook of the form that listens to it; other contexts call this for their events.
     *
     * @param string|null $occurrence tells repeated events of one submission apart, such as the second refund
     */
    public function queue(WizardFormInterface $form, WizardSubmissionInterface $submission, WebhookEvent $event, ?string $occurrence = null): void
    {
        foreach ($form->getWebhooks() as $webhook) {
            if ($webhook->listensTo($event)) {
                $this->bus->dispatch(new SendWebhook($submission->getUuid(), $webhook->id, $event->value, $occurrence));
            }
        }
    }
}
