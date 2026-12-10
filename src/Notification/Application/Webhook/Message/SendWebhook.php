<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Webhook\Message;

/**
 * Delivers one webhook attempt. Route it to an async transport.
 *
 * @api class name is stable for messenger routing (`framework.messenger.routing`); constructing or dispatching it is internal
 */
final readonly class SendWebhook
{
    /**
     * @param string|null $occurrence tells repeated events of one submission apart, such as the second refund
     *
     * @internal
     */
    public function __construct(
        public string $submissionUuid,
        public string $webhookId,
        public string $event,
        public ?string $occurrence = null,
    ) {
    }
}
