<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Domain\Tax;

/**
 * The kind of VAT a price falls under; the rate follows from the country and the date.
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

    /**
     * The key of a price field's setting that holds its category.
     */
    public const string CONFIG_KEY = 'taxCategory';

    /**
     * The key of a price field's setting that says its prices are entered without tax.
     */
    public const string PRICES_EXCLUDE_TAX_KEY = 'pricesExcludeTax';

    /**
     * Reads a price field's category setting.
     */
    public static function fromConfig(mixed $value): ?self
    {
        return \is_string($value) ? self::tryFrom($value) : null;
    }
}
