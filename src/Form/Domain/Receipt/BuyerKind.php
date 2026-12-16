<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Receipt;

/**
 * A consumer sees the prices they pay and the tax they contain, a business the subtotal and the tax per rate.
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
