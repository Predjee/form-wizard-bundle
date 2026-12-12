<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application\FieldType;

use Yiggle\Hive\Form\Domain\FieldType\AsFieldType;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\Model\FieldConfig;
use Yiggle\Hive\Pricing\Domain\FieldType\FieldPriceInterface;
use Yiggle\Hive\Pricing\Domain\FieldType\PriceItem;
use Yiggle\Hive\Shared\Domain\Money\Currency;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

/**
 * Every chosen option with a price is an item of its own.
 *
 * @internal
 */
#[AsFieldType(CoreFieldType::CHOICE_WITH_PRICE)]
final readonly class ChoicePrice implements FieldPriceInterface
{
    #[\Override]
    public function priceItems(array $config, mixed $value, Currency $currency): array
    {
        $selected = self::selected($value);

        $items = [];
        foreach (FieldConfig::of($config)->options() as $option) {
            $cents = $this->optionMinor($option, $currency);
            if ($cents > 0 && \in_array($option['value'], $selected, true)) {
                $items[] = new PriceItem(1, $cents, $option['value'], $option['label'], TaxCategory::fromConfig($option['taxCategory']), SupplyKind::tryFrom($option['supplyKind'] ?? ''));
            }
        }

        return $items;
    }

    #[\Override]
    public function receiptDescription(array $config, mixed $value, Currency $currency): ?string
    {
        $selected = self::selected($value);

        $labels = [];
        foreach (FieldConfig::of($config)->options() as $option) {
            if (\in_array((string) $option['value'], $selected, true)) {
                $labels[] = (string) $option['label'];
            }
        }

        return $labels !== [] ? implode(', ', $labels) : null;
    }

    #[\Override]
    public function triggersReceiptUpdate(array $config): bool
    {
        return array_any(FieldConfig::of($config)->options(), static fn (array $option): bool => \is_int($option['priceMinor'] ?? null) ? $option['priceMinor'] > 0 : Currency::isPositive($option['price'] ?? 0));
    }

    /**
     * @param array<string, mixed> $option
     */
    private function optionMinor(array $option, Currency $currency): int
    {
        return \is_int($option['priceMinor'] ?? null) ? $option['priceMinor'] : $currency->toMinor($option['price'] ?? 0);
    }

    /**
     * @return list<string>
     */
    private static function selected(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        return array_values(array_map(strval(...), \is_array($value) ? $value : [$value]));
    }
}
