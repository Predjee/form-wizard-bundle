<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Refund;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\Hive\Commerce\Domain\Event\OrderRefundedEvent;
use Yiggle\Hive\Commerce\Domain\Mail\StatusMailType;
use Yiggle\Hive\Form\Domain\Webhook\WebhookEvent;
use Yiggle\Hive\Mail\Application\Message\SendStatusMail;
use Yiggle\Hive\Webhook\Application\EventListener\WebhookTrigger;

/**
 * Tells the customer and the form's webhooks about each refund. Runs after the credit note is issued, so the mail
 * can link to it.
 *
 * @internal
 */
final readonly class RefundNotifier
{
    public function __construct(
        private MessageBusInterface $bus,
        private WebhookTrigger $webhooks,
    ) {
    }

    #[AsEventListener(priority: -10)]
    public function __invoke(OrderRefundedEvent $event): void
    {
        if ($event->refund === null) {
            return;
        }
        $submission = $event->order->getSubmission();
        $form = $submission->getForm();
        $occurrence = (string) $event->refund->getSequence();

        if ($form->getMailSettings()->getStatusMail(StatusMailType::PaymentRefunded)->enabled) {
            $this->bus->dispatch(new SendStatusMail($submission->getUuid(), StatusMailType::PaymentRefunded->value, $occurrence));
        }
        $this->webhooks->queue($form, $submission, WebhookEvent::Refunded, $occurrence);
    }
}
