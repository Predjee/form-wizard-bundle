<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Model;

/**
 * @api
 * @experimental
 */
enum InvoiceType: string
{
    case Invoice = 'invoice';
    case CreditNote = 'credit_note';
}
