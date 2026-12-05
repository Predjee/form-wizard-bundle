<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Domain\Model;

/**
 * @internal
 */
enum ReservationState: string
{
    /**
     * Waiting for a payment, until the reservation expires.
     */
    case Held = 'held';

    /**
     * Paid or free: the places stay taken.
     */
    case Confirmed = 'confirmed';

    /**
     * Given back for someone else: the payment failed, expired or was cancelled, or the order was refunded.
     */
    case Released = 'released';
}
