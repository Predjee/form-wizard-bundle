<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Webhook\Admin\Message;

/**
 * Gives one saved webhook a new signing secret and returns it. Handled on `sulu_message_bus`.
 *
 * @internal
 */
final readonly class RotateWebhookSecretMessage
{
    public function __construct(
        public string $formUuid,
        public string $webhookId,
    ) {
    }
}
