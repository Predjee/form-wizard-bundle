<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\Application\Message;

/**
 * Delivers one webhook attempt. Route it to an async transport.
 *
 * @api class name is stable for messenger routing (`framework.messenger.routing`); constructing or dispatching it is internal
 */
final readonly class SendWebhook
{
    /**
     * @internal
     */
    public function __construct(
        public string $submissionUuid,
        public string $webhookId,
        public string $event,
    ) {
    }
}
