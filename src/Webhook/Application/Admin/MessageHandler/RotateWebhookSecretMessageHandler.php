<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\Webhook;
use Yiggle\FormWizardBundle\Webhook\Application\Admin\Message\RotateWebhookSecretMessage;
use Yiggle\FormWizardBundle\Webhook\Application\Admin\WebhookNotFound;

/**
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class RotateWebhookSecretMessageHandler
{
    public function __construct(
        private WizardFormRepositoryInterface $forms,
    ) {
    }

    public function __invoke(RotateWebhookSecretMessage $message): string
    {
        $form = $this->forms->findByUuid($message->formUuid) ?? throw WebhookNotFound::on($message->formUuid, $message->webhookId);
        $secret = bin2hex(random_bytes(32));
        $found = false;
        $webhooks = array_map(static function (Webhook $webhook) use ($message, $secret, &$found): Webhook {
            if ($webhook->id !== $message->webhookId) {
                return $webhook;
            }
            $found = true;

            return new Webhook($webhook->id, $webhook->url, $webhook->events, $secret);
        }, $form->getWebhooks());
        if (! $found) {
            throw WebhookNotFound::on($message->formUuid, $message->webhookId);
        }

        $form->setWebhooks($webhooks);

        return $secret;
    }
}
