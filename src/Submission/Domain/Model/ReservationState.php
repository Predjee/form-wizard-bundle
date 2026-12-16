<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Domain\Model;

/**
 * @internal
 */
enum ReservationState: string
{
    /**
     * Until the reservation expires.
     */
    case Held = 'held';

    /**
     * The places stay taken.
     */
    case Confirmed = 'confirmed';

    /**
     * The payment failed, expired or was cancelled, or the order was refunded.
     */
    case Released = 'released';
}
