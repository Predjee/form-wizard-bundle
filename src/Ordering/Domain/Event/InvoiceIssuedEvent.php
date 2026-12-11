<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Event;

use Yiggle\Hive\Ordering\Domain\Model\InvoiceInterface;

/**
 * An invoice was issued for a paid order. Dispatched synchronously once per invoice, after it is stored.
 *
 * @api
 * @experimental
 */
final readonly class InvoiceIssuedEvent
{
    public function __construct(
        public InvoiceInterface $invoice,
    ) {
    }
}
