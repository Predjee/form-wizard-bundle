<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Model;

/**
 * Whether a paying form sends an invoice: the answer to "Send an invoice?" on the Payment tab.
 *
 * @api
 */
enum InvoiceMode: string
{
    case Off = 'off';
    case OnPayment = 'on_payment';
}
