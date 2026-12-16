<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Domain\Tax;

/**
 * The rate follows from country and date.
 *
 * @api
 */
enum TaxCategory: string
{
    case Standard = 'standard';
    case Reduced = 'reduced';
    case SecondReduced = 'reduced_2';
    case Zero = 'zero';
    case Exempt = 'exempt';

    public const string CONFIG_KEY = 'taxCategory';

    public const string PRICES_EXCLUDE_TAX_KEY = 'pricesExcludeTax';

    public static function fromConfig(mixed $value): ?self
    {
        return \is_string($value) ? self::tryFrom($value) : null;
    }
}
