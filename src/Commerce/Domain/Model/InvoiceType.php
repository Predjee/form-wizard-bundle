<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Model;

/**
 * @api
 */
enum InvoiceType: string
{
    case Invoice = 'invoice';
    case CreditNote = 'credit_note';
}
