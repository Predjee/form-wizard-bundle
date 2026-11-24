<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Message;

final readonly class SendWebhook
{
    public function __construct(
        public string $submissionUuid,
        public string $webhookId,
        public string $event,
    ) {
    }
}
