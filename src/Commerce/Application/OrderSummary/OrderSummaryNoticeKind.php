<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\OrderSummary;

/**
 * A state the order summary tells the visitor about in plain text (ADR 020).
 *
 * @api
 */
enum OrderSummaryNoticeKind: string
{
    case VatNumberChecking = 'vat_number_checking';
    case VatNumberInvalid = 'vat_number_invalid';
    case SoldOut = 'sold_out';
    case PriceChanged = 'price_changed';

    /**
     * Messages the visitor has to act on before they can continue.
     */
    public function isBlocking(): bool
    {
        return $this === self::VatNumberInvalid || $this === self::SoldOut;
    }
}
