<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Application\Money;

use Yiggle\Hive\Shared\Domain\Money\Currency;

/**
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
