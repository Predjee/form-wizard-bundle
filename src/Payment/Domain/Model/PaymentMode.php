<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Domain\Model;

/**
 * How visitors pay a form that costs money. Whether it costs money follows from its prices, never from
 * this answer.
 *
 * @api
 * @experimental
 */
enum PaymentMode: string
{
    /**
     * In cash or by bank transfer, outside the site: the submission completes at once.
     */
    case Offline = 'offline';

    /**
     * Through a payment provider when the visitor sends the form.
     */
    case Online = 'online';
}
