<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\Application\MessageHandler;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Yiggle\FormWizardBundle\Form\Application\Locale\FormLocale;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\WebhookEvent;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Webhook\Application\Delivery\WebhookSender;
use Yiggle\FormWizardBundle\Webhook\Application\Message\SendWebhook;
use Yiggle\FormWizardBundle\Webhook\Application\Payload\WebhookPayloadBuilder;
use Yiggle\FormWizardBundle\Webhook\Domain\Model\WebhookAttempt;
use Yiggle\FormWizardBundle\Webhook\Domain\Repository\WebhookAttemptRepositoryInterface;

/**
 * Posts the payload through {@see WebhookSender}. A failed delivery throws, so Messenger retries it with the
 * transport's retry strategy (backoff); every attempt is logged for the admin.
 *
 * @internal
 */
#[AsMessageHandler]
final readonly class SendWebhookHandler
{
    public function __construct(
        private WebhookSender $sender,
        private WizardSubmissionRepositoryInterface $submissions,
        private WebhookPayloadBuilder $payloads,
        private WebhookAttemptRepositoryInterface $attempts,
        private FormLocale $locale,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function __invoke(SendWebhook $message): void
    {
        $submission = $this->submissions->findByUuid($message->submissionUuid);
        $event = WebhookEvent::tryFrom($message->event);
        $webhook = null;
        foreach ($submission?->getForm()->getWebhooks() ?? [] as $candidate) {
            if ($candidate->id === $message->webhookId) {
                $webhook = $candidate;
            }
        }
        if ($submission === null || $event === null || $webhook === null) {
            return;
        }

        $deliveryId = hash('sha256', $message->submissionUuid . '|' . $message->webhookId . '|' . $message->event . ($message->occurrence === null ? '' : '|' . $message->occurrence));
        $payload = $this->locale->run($submission->getForm(), fn (): array => $this->payloads->build($submission, $event, $deliveryId));
        $result = $this->sender->send($webhook, $event, $deliveryId, $payload);

        $this->attempts->record(new WebhookAttempt(
            $submission->getForm()->getUuid(),
            $message->webhookId,
            $message->submissionUuid,
            $message->event,
            $webhook->url,
            $result->statusCode,
            $result->error,
            $result->durationMs,
        ));

        if ($result->refused) {
            throw new UnrecoverableMessageHandlingException('Webhook URL is not allowed.');
        }
        if (! $result->isSuccessful()) {
            $this->logger->warning('Form wizard: webhook delivery failed, Messenger will retry.', [
                'webhook' => $webhook->id,
                'submission' => $submission->getUuid(),
                'error' => $result->error,
            ]);

            throw new \RuntimeException(\sprintf('Webhook delivery failed: %s', $result->error));
        }
    }
}
