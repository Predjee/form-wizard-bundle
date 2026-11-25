<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\Application\MessageHandler;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Yiggle\FormWizardBundle\Form\Application\Locale\FormLocale;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\WebhookEvent;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\WebhookUrlPolicy;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Webhook\Application\Message\SendWebhook;
use Yiggle\FormWizardBundle\Webhook\Application\Payload\WebhookPayloadBuilder;
use Yiggle\FormWizardBundle\Webhook\Domain\Model\WebhookAttempt;
use Yiggle\FormWizardBundle\Webhook\Domain\Repository\WebhookAttemptRepositoryInterface;

/**
 * Posts the payload with an HMAC signature. A failed delivery throws, so Messenger retries it with the
 * transport's retry strategy (backoff); every attempt is logged for the admin.
 *
 * @internal
 */
#[AsMessageHandler]
final readonly class SendWebhookHandler
{
    public const string SIGNATURE_HEADER = 'X-Form-Wizard-Signature';

    private HttpClientInterface $httpClient;

    public function __construct(
        HttpClientInterface $httpClient,
        private WizardSubmissionRepositoryInterface $submissions,
        private WebhookPayloadBuilder $payloads,
        private WebhookAttemptRepositoryInterface $attempts,
        private FormLocale $locale,
        private LoggerInterface $logger = new NullLogger(),
    ) {
        // Refuses private and reserved addresses after DNS resolution, also on redirects.
        $this->httpClient = new NoPrivateNetworkHttpClient($httpClient);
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

        if (! WebhookUrlPolicy::isAllowed($webhook->url)) {
            $this->record($submission->getForm()->getUuid(), $message, $webhook->url, null, 'Not an https address on the internet.', 0);

            throw new UnrecoverableMessageHandlingException('Webhook URL is not allowed.');
        }

        $deliveryId = hash('sha256', $message->submissionUuid . '|' . $message->webhookId . '|' . $message->event);
        $payload = $this->locale->run($submission->getForm(), fn (): array => $this->payloads->build($submission, $event, $deliveryId));
        $body = json_encode($payload, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
        $timestamp = time();

        $started = hrtime(true);
        $status = null;
        $error = null;
        try {
            $response = $this->httpClient->request('POST', $webhook->url, [
                'body' => $body,
                'timeout' => 10,
                'max_redirects' => 0,
                'headers' => [
                    'Content-Type' => 'application/json',
                    'User-Agent' => 'yiggle-form-wizard-webhook/1',
                    'X-Form-Wizard-Event' => $event->value,
                    'X-Form-Wizard-Delivery' => $deliveryId,
                    self::SIGNATURE_HEADER => self::sign($webhook->secret, $timestamp, $body),
                ],
            ]);
            $status = $response->getStatusCode();
            if ($status < 200 || $status >= 300) {
                $error = \sprintf('The receiver answered %d.', $status);
            }
        } catch (ExceptionInterface $exception) {
            $error = mb_substr($exception->getMessage(), 0, 500);
        }

        $this->record($submission->getForm()->getUuid(), $message, $webhook->url, $status, $error, (int) ((hrtime(true) - $started) / 1_000_000));

        if ($error !== null) {
            $this->logger->warning('Form wizard: webhook delivery failed, Messenger will retry.', [
                'webhook' => $webhook->id,
                'submission' => $submission->getUuid(),
                'error' => $error,
            ]);

            throw new \RuntimeException(\sprintf('Webhook delivery failed: %s', $error));
        }
    }

    /**
     * `t=<unix time>,v1=<hex HMAC-SHA256 of "<unix time>.<body>">`; receivers reject old timestamps against replays.
     */
    public static function sign(string $secret, int $timestamp, string $body): string
    {
        return \sprintf('t=%d,v1=%s', $timestamp, hash_hmac('sha256', $timestamp . '.' . $body, $secret));
    }

    private function record(string $formUuid, SendWebhook $message, string $url, ?int $status, ?string $error, int $durationMs): void
    {
        $this->attempts->record(new WebhookAttempt($formUuid, $message->webhookId, $message->submissionUuid, $message->event, $url, $status, $error, $durationMs));
    }
}
