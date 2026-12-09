<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Infrastructure\Sulu\Settings;

use Yiggle\Hive\Commerce\Domain\Model\PaymentMode;

/**
 * Whether a form costs money and how visitors pay, as conditions on the *Payment* tab, over `pricedFields` from
 * {@see PaymentSection::read()} and the fixed amount as it is typed.
 *
 * @internal
 */
final class PaymentConditions
{
    public const string COSTS_MONEY = '(pricedFields == true || fixedAmount > 0)';

    public const string FREE = '!' . self::COSTS_MONEY;

    public const string ONLINE = self::COSTS_MONEY . ' && paymentMode == "' . PaymentMode::Online->value . '"';
}
