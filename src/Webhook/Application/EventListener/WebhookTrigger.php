<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\Application\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\WebhookEvent;
use Yiggle\FormWizardBundle\Submission\Application\Event\WizardSubmissionCompletedEvent;
use Yiggle\FormWizardBundle\Submission\Application\Event\WizardSubmissionCreatedEvent;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Webhook\Application\Message\SendWebhook;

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

    private function queue(WizardFormInterface $form, WizardSubmissionInterface $submission, WebhookEvent $event): void
    {
        foreach ($form->getWebhooks() as $webhook) {
            if ($webhook->listensTo($event)) {
                $this->bus->dispatch(new SendWebhook($submission->getUuid(), $webhook->id, $event->value));
            }
        }
    }
}
