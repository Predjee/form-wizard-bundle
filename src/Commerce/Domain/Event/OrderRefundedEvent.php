<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Event;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;

/**
 * A payment of the order was refunded in full at the payment provider. Dispatched synchronously once per refunded
 * payment; `refundKey` identifies that refund.
 *
 * @api
 */
final readonly class OrderRefundedEvent
{
    public function __construct(
        public Order $order,
        public string $refundKey,
    ) {
    }
}
