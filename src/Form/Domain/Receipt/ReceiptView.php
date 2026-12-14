<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Receipt;

/**
 * How a receipt shows tax to its buyer: a consumer sees the prices they pay and how much tax they contain, a business
 * sees the subtotal excluding tax and the tax per rate.
 *
 * @internal
 */
enum ReceiptView: string
{
    case Consumer = 'consumer';
    case Business = 'business';

    public static function forBuyer(bool $business): self
    {
        return $business ? self::Business : self::Consumer;
    }

    public function isBusiness(): bool
    {
        return $this === self::Business;
    }
}
