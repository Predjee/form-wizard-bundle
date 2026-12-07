<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Domain\Event;

use Yiggle\Hive\Commerce\Domain\Model\Invoice;

/**
 * A credit note was issued for a refunded invoice. Dispatched synchronously once per credit note, after it is stored.
 *
 * @api
 */
final readonly class CreditNoteIssuedEvent
{
    public function __construct(
        public Invoice $invoice,
    ) {
    }
}
