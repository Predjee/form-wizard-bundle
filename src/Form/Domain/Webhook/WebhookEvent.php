<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Webhook;

/**
 * @api
 */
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
