<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Model\Webhook;

enum WebhookEvent: string
{
    /**
     * A submission was stored, before any payment.
     */
    case Created = 'submission.created';

    /**
     * The payment succeeded, or the form was completed without payment.
     */
    case Completed = 'submission.completed';
}
