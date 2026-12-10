<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application\FieldType;

use Yiggle\Hive\Form\Domain\FieldType\AsFieldType;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\QuantityRange;
use Yiggle\Hive\Form\Domain\Model\FieldConfig;
use Yiggle\Hive\Pricing\Domain\FieldType\FieldPriceInterface;
use Yiggle\Hive\Pricing\Domain\FieldType\PriceItem;
use Yiggle\Hive\Shared\Domain\Money\Currency;

/**
 * The quantity times the unit price, as one item.
 *
 * @internal
 */
#[AsFieldType(CoreFieldType::QUANTITY_WITH_PRICE)]
final readonly class QuantityPrice implements FieldPriceInterface
{
    #[\Override]
    public function priceItems(array $config, mixed $value, Currency $currency): array
    {
        $quantity = QuantityRange::quantityOf($value);
        $unitCents = $this->unitMinor($config, $currency);
        if ($quantity <= 0 || $quantity > QuantityRange::of($config)->max || $unitCents === 0) {
            return [];
        }

        return [new PriceItem($quantity, $unitCents, description: $this->receiptDescription($config, $value, $currency))];
    }

    #[\Override]
    public function receiptDescription(array $config, mixed $value, Currency $currency): ?string
    {
        $quantity = QuantityRange::quantityOf($value);
        if ($quantity <= 0) {
            return null;
        }

        // The receipt shows the label and the amount in the form's currency; the description adds "3 × 15,00".
        return \sprintf('%d × %s', $quantity, number_format((float) $currency->toDecimal($this->unitMinor($config, $currency)), $currency->fractionDigits, ',', '.'));
    }

    #[\Override]
    public function triggersReceiptUpdate(array $config): bool
    {
        return Currency::isPositive(FieldConfig::of($config)->get('price'));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function unitMinor(array $config, Currency $currency): int
    {
        return max(0, $currency->toMinor(FieldConfig::of($config)->get('price')));
    }
}
