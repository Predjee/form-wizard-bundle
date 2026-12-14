<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Invoice\Message;

/**
 * Issues the invoices that paid orders missed while a business detail was missing. Route it to an async transport.
 *
 * @api class name is stable for messenger routing (`framework.messenger.routing`); constructing or dispatching it is internal
 * @experimental
 */
final readonly class IssueMissedInvoices
{
}
