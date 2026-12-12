<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Webhook\Admin\Message;

/**
 * Posts a signed sample payload to one saved webhook and returns the result. Handled on `sulu_message_bus`.
 *
 * @internal
 */
final readonly class SendWebhookTestMessage
{
    public function __construct(
        public string $formUuid,
        public string $webhookId,
    ) {
    }
}
