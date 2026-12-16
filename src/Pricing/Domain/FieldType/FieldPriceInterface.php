<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Domain\FieldType;

use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypePart;
use Yiggle\Hive\Shared\Domain\Money\Currency;
use Yiggle\Hive\Shared\Domain\Types;

/**
 * Register it with `#[AsFieldType('key')]` under the key of the field type it prices.
 *
 * @phpstan-import-type Config from Types
 * @api
 */
#[FieldTypePart(self::FIELD_PRICE_TAG)]
interface FieldPriceInterface
{
    public const string FIELD_PRICE_TAG = CoreFieldType::PRICE_PART;

    /**
     * Each item becomes its own receipt and order line. Items come from the field's settings only: a value the settings
     * do not allow yields none. Prices in the settings are decimals; the currency turns them into minor units.
     *
     * @param Config $config
     * @return list<PriceItem>
     */
    public function priceItems(array $config, mixed $value, Currency $currency): array;

    /**
     * Such as the chosen options or "3 × 15,00".
     *
     * @param Config $config
     */
    public function receiptDescription(array $config, mixed $value, Currency $currency): ?string;

    /**
     * True when a change of the answer can change the price, so the website updates the receipt.
     *
     * @param Config $config
     */
    public function triggersReceiptUpdate(array $config): bool;
}
