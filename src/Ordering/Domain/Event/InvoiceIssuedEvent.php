<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Event;

use Yiggle\Hive\Ordering\Domain\Model\InvoiceInterface;

/**
 * Dispatched synchronously once per invoice, after it is stored.
 *
 * @api
 */
final readonly class InvoiceIssuedEvent
{
    public function __construct(
        public InvoiceInterface $invoice,
    ) {
    }
}
