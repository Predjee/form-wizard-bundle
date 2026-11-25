<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\Application\Message;

/**
 * @internal
 */
final readonly class SendWebhook
{
    public function __construct(
        public string $submissionUuid,
        public string $webhookId,
        public string $event,
    ) {
    }
}
