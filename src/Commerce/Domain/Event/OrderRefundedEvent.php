<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Event;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Refund;

/**
 * Money of the order went back to the customer: all of it or part of it. Dispatched synchronously once per refund,
 * when the payment provider confirms it; `refundKey` identifies that refund and `refund` holds its lines and amount.
 *
 * @api
 */
final readonly class OrderRefundedEvent
{
    public function __construct(
        public Order $order,
        public string $refundKey,
        public ?Refund $refund = null,
    ) {
    }
}
