<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\UserInterface\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Yiggle\Hive\Shared\Application\Money\MoneyFormatter;

/**
 * `{{ amountMinor|hive_money(currency, locale) }}`: an amount in whole minor units with the currency's own decimals,
 * in the given locale or the current one.
 *
 * @internal
 */
final class MoneyExtension extends AbstractExtension
{
    public function __construct(
        private readonly MoneyFormatter $money = new MoneyFormatter(),
    ) {
    }

    #[\Override]
    public function getFilters(): array
    {
        return [
            new TwigFilter('hive_money', $this->format(...)),
        ];
    }

    public function format(int $minor, string $currency, ?string $locale = null): string
    {
        return $this->money->format($minor, $currency, $locale ?? \Locale::getDefault());
    }
}
