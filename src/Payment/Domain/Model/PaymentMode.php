<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Domain\Model;

/**
 * Whether it costs money follows from its prices, never from this.
 *
 * @api
 */
enum PaymentMode: string
{
    /**
     * In cash or by transfer, outside the site: the submission completes at once.
     */
    case Offline = 'offline';

    case Online = 'online';
}
