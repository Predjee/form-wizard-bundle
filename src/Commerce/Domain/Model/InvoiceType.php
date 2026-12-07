<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Domain\Model;

/**
 * @api
 */
enum InvoiceType: string
{
    case Invoice = 'invoice';
    case CreditNote = 'credit_note';
}
