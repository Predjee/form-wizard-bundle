<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Event;

use Yiggle\Hive\Ordering\Domain\Model\InvoiceInterface;

/**
 * A credit note was issued for a refunded invoice. Dispatched synchronously once per credit note, after it is stored.
 *
 * @api
 * @experimental
 */
final readonly class CreditNoteIssuedEvent
{
    public function __construct(
        public InvoiceInterface $invoice,
    ) {
    }
}
