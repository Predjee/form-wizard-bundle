<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application\OrderSummary;

/**
 * @api
 */
enum OrderSummaryNoticeKind: string
{
    case VatNumberChecking = 'vat_number_checking';
    case VatNumberInvalid = 'vat_number_invalid';
    case SoldOut = 'sold_out';
    case PriceChanged = 'price_changed';

    public function isBlocking(): bool
    {
        return $this === self::VatNumberInvalid || $this === self::SoldOut;
    }
}
