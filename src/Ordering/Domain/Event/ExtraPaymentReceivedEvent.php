<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Event;

use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;

/**
 * A payment completed that the order does not keep: the order was paid already, or its registration was cancelled.
 * The money stays with the seller until an editor sends it back. Dispatched synchronously once per payment, after
 * the payment and its order are stored.
 *
 * @api
 * @experimental
 */
final readonly class ExtraPaymentReceivedEvent
{
    public function __construct(
        public OrderInterface $order,
        public SubmissionPaymentInterface $payment,
    ) {
    }
}
