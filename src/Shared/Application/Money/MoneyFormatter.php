<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Application\Money;

use Yiggle\Hive\Shared\Domain\Money\Currency;

/**
 * Amounts in whole minor units as text in a locale, with the currency's own decimals: `€ 12,50`, `￥1,000`,
 * `KWD 1.250`. The admin and the templates never format amounts themselves.
 *
 * @internal
 */
final readonly class MoneyFormatter
{
    public function format(int $minor, string $currency, string $locale): string
    {
        $formatter = new \NumberFormatter($locale, \NumberFormatter::CURRENCY);
        $currency = Currency::of($currency);

        return (string) $formatter->formatCurrency((float) $currency->toDecimal($minor), $currency->code);
    }
}
