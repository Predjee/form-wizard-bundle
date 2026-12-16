<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Webhook;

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

    /**
     * An editor cancelled the registration. Money is not refunded by it; a refund sends its own event.
     */
    case Cancelled = 'submission.cancelled';

    /**
     * Once per refund. Only with Commerce.
     */
    case Refunded = 'submission.refunded';
}
