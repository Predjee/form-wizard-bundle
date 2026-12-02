<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\Application\Admin;

/**
 * Thrown when an admin action addresses a form or a saved webhook that does not exist.
 *
 * @internal
 */
final class WebhookNotFound extends \RuntimeException
{
    public static function on(string $formUuid, string $webhookId): self
    {
        return new self(\sprintf('Webhook "%s" not found on form "%s".', $webhookId, $formUuid));
    }
}
