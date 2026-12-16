<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Model;

/**
 * @api
 */
enum InvoiceMode: string
{
    case Off = 'off';
    case OnPayment = 'on_payment';
}
