<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Webhook\Delivery;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Yiggle\Hive\Form\Domain\Webhook\Webhook;
use Yiggle\Hive\Form\Domain\Webhook\WebhookEvent;
use Yiggle\Hive\Form\Domain\Webhook\WebhookUrlPolicy;
use Yiggle\Hive\Notification\Application\Webhook\Payload\WebhookPayloadBuilder;

/**
 * Posts a signed payload to a webhook. Real deliveries and test messages both go through here, so they share the
 * signing and the address rules.
 *
 * @internal
 */
final readonly class WebhookSender
{
    public const string SIGNATURE_HEADER = 'X-Hive-Signature';

    public const string TEST_HEADER = 'X-Hive-Test';

    private HttpClientInterface $httpClient;

    public function __construct(
        HttpClientInterface $httpClient,
        private ClockInterface $clock = new NativeClock(),
    ) {
        // Refuses private and reserved addresses after DNS resolution, also on redirects.
        $this->httpClient = new NoPrivateNetworkHttpClient($httpClient);
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $extraHeaders
     */
    public function send(Webhook $webhook, WebhookEvent $event, string $deliveryId, array $payload, array $extraHeaders = []): WebhookDeliveryResult
    {
        if (! WebhookUrlPolicy::isAllowed($webhook->url)) {
            return WebhookDeliveryResult::refused();
        }

        $body = json_encode($payload, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
        $timestamp = $this->clock->now()->getTimestamp();
        $started = hrtime(true);

        try {
            $response = $this->httpClient->request('POST', $webhook->url, [
                'body' => $body,
                'timeout' => 10,
                'max_redirects' => 0,
                'headers' => [
                    'Content-Type' => 'application/json',
                    'User-Agent' => 'yiggle-hive-webhook/' . WebhookPayloadBuilder::VERSION,
                    'X-Hive-Event' => $event->value,
                    'X-Hive-Delivery' => $deliveryId,
                    self::SIGNATURE_HEADER => self::sign($webhook->secret, $timestamp, $body),
                    ...$extraHeaders,
                ],
            ]);

            return WebhookDeliveryResult::answered($response->getStatusCode(), self::elapsedMs($started));
        } catch (ExceptionInterface $exception) {
            return WebhookDeliveryResult::failed($exception->getMessage(), self::elapsedMs($started));
        }
    }

    /**
     * `t=<unix time>,v1=<hex HMAC-SHA256 of "<unix time>.<body>">`; receivers reject old timestamps against replays.
     */
    public static function sign(string $secret, int $timestamp, string $body): string
    {
        return \sprintf('t=%d,v1=%s', $timestamp, hash_hmac('sha256', $timestamp . '.' . $body, $secret));
    }

    private static function elapsedMs(int $started): int
    {
        return (int) ((hrtime(true) - $started) / 1_000_000);
    }
}
