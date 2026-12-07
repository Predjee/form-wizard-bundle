<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Domain\Event;

use Yiggle\Hive\Commerce\Domain\Model\Invoice;

/**
 * An invoice was issued for a paid order. Dispatched synchronously once per invoice, after it is stored.
 *
 * @api
 */
final readonly class InvoiceIssuedEvent
{
    public function __construct(
        public Invoice $invoice,
    ) {
    }
}
