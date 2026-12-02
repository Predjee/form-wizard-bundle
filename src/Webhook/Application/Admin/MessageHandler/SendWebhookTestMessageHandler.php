<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Uid\Uuid;
use Yiggle\FormWizardBundle\Form\Application\Locale\FormLocale;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\WebhookEvent;
use Yiggle\FormWizardBundle\Submission\Application\Sample\SampleSubmissionFactory;
use Yiggle\FormWizardBundle\Webhook\Application\Admin\Message\SendWebhookTestMessage;
use Yiggle\FormWizardBundle\Webhook\Application\Admin\WebhookNotFound;
use Yiggle\FormWizardBundle\Webhook\Application\Delivery\WebhookDeliveryResult;
use Yiggle\FormWizardBundle\Webhook\Application\Delivery\WebhookSender;
use Yiggle\FormWizardBundle\Webhook\Application\Payload\WebhookPayloadBuilder;

/**
 * The test message has the payload of a real delivery, built from example answers. It is not logged as an attempt,
 * so the last delivery on the card stays a real one.
 *
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class SendWebhookTestMessageHandler
{
    private const string SAMPLE_EMAIL = 'test@example.com';

    public function __construct(
        private WizardFormRepositoryInterface $forms,
        private SampleSubmissionFactory $samples,
        private WebhookPayloadBuilder $payloads,
        private WebhookSender $sender,
        private FormLocale $locale,
    ) {
    }

    public function __invoke(SendWebhookTestMessage $message): WebhookDeliveryResult
    {
        $form = $this->forms->findByUuid($message->formUuid) ?? throw WebhookNotFound::on($message->formUuid, $message->webhookId);
        $webhook = null;
        foreach ($form->getWebhooks() as $candidate) {
            if ($candidate->id === $message->webhookId) {
                $webhook = $candidate;
            }
        }
        if ($webhook === null) {
            throw WebhookNotFound::on($message->formUuid, $message->webhookId);
        }

        $event = $webhook->events[0] ?? WebhookEvent::Completed;
        $deliveryId = hash('sha256', 'test|' . Uuid::v7()->toRfc4122());
        /** @var array<string, mixed> $payload */
        $payload = $this->locale->run($form, fn (): array => $this->payloads->build(
            $this->samples->create($form, self::SAMPLE_EMAIL, null),
            $event,
            $deliveryId,
        ));

        return $this->sender->send($webhook, $event, $deliveryId, $payload, [
            WebhookSender::TEST_HEADER => '1',
        ]);
    }
}
