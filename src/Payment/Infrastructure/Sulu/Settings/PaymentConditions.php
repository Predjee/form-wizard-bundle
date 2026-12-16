<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Infrastructure\Sulu\Settings;

use Yiggle\Hive\Payment\Domain\Model\PaymentMode;

/**
 * Over `pricedFields` from {@see PaymentSection::read()} and the fixed amount as it is typed.
 *
 * @internal
 */
final class PaymentConditions
{
    public const string COSTS_MONEY = '(pricedFields == true || fixedAmount > 0)';

    public const string FREE = '!' . self::COSTS_MONEY;

    public const string ONLINE = self::COSTS_MONEY . ' && paymentMode == "' . PaymentMode::Online->value . '"';
}
