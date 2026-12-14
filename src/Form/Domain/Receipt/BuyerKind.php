<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Receipt;

/**
 * Who a receipt is for, as the form's buyers and the customer's answers decide it: a consumer sees the prices they pay
 * and the tax they contain, a business the subtotal excluding tax and the tax per rate.
 *
 * @internal
 */
enum BuyerKind: string
{
    case Consumer = 'consumer';
    case Business = 'business';

    public static function fromBusiness(bool $business): self
    {
        return $business ? self::Business : self::Consumer;
    }

    public function isBusiness(): bool
    {
        return $this === self::Business;
    }
}
