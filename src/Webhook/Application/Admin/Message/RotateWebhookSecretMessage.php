<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\Application\Admin\Message;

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
