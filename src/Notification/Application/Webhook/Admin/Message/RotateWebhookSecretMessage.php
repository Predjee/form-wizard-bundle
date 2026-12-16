<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Webhook\Admin\Message;

/**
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
