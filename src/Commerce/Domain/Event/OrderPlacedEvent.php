<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Event;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;

/**
 * A submission with prices was placed and its order stored. Dispatched synchronously once per order, after the
 * submission's created event.
 *
 * @api
 */
final readonly class OrderPlacedEvent
{
    public function __construct(
        public Order $order,
    ) {
    }
}
