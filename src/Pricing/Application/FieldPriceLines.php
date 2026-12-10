<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application;

use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Pricing\Application\FieldType\FieldPriceRegistry;
use Yiggle\Hive\Shared\Domain\Money\Currency;
use Yiggle\Hive\Shared\Domain\Types;

/**
 * The receipt lines of one answered question: its base price, the price of its answer, and for a repeatable group
 * the prices of every row, nested groups included.
 *
 * @internal
 *
 * @phpstan-import-type Config from Types
 */
final readonly class FieldPriceLines
{
    private const string REPEATABLE_GROUP = 'wizard_repeatable_group';

    public function __construct(
        private FieldPriceRegistry $prices,
    ) {
    }

    public function add(StepField $stepField, mixed $value, PendingReceipt $receipt, Currency $currency): void
    {
        $field = $stepField->getField();
        $name = $field->getName();
        $fallback = $field->getLabel();
        $config = $field->getConfig();
        $type = $field->getType();

        if (self::isEmpty($value)) {
            $this->addBasePrice($stepField, $config, $fallback, $receipt, $currency);

            return;
        }

        if ($type === self::REPEATABLE_GROUP) {
            $group = new PriceGroup($name, (string) ($config['receiptLabel'] ?? $config['label'] ?? $fallback));
            $this->addGroup($group, $config, $value, $receipt, $currency, $field->getUuid());
            $this->addBasePrice($stepField, $config, $fallback, $receipt, $currency, $group);

            return;
        }

        if ($this->prices->prices($type)) {
            $this->addAnswer($config, $type, $value, $fallback, $receipt, $currency, $field->getUuid());
        }
        $this->addBasePrice($stepField, $config, $fallback, $receipt, $currency);
    }

    /**
     * @param Config $groupConfig
     */
    private function addGroup(PriceGroup $group, array $groupConfig, mixed $groupValue, PendingReceipt $receipt, Currency $currency, string $sourceField): void
    {
        $rowFields = $groupConfig['rowFields'] ?? [];
        if (! \is_array($groupValue) || ! \is_array($rowFields) || $rowFields === []) {
            return;
        }

        foreach (self::rows($groupValue) as $index => $row) {
            $itemTitle = (string) ($groupConfig['rowLabel'] ?? ('# ' . ($index + 1)));

            foreach ($rowFields as $rowField) {
                if (! \is_array($rowField)) {
                    continue;
                }
                $type = (string) ($rowField['type'] ?? '');
                $name = (string) ($rowField['name'] ?? '');
                $value = $row[$name] ?? null;
                if ($type === '' || $name === '' || self::isEmpty($value)) {
                    continue;
                }

                if ($type === self::REPEATABLE_GROUP) {
                    $nested = new PriceGroup($group->key . '.' . $name, (string) ($rowField['receiptLabel'] ?? $rowField['label'] ?? $name));
                    $this->addGroup($nested, $rowField, $value, $receipt, $currency, $sourceField);
                    continue;
                }
                if (! $this->prices->prices($type)) {
                    continue;
                }

                $this->addAnswer(
                    config: $rowField,
                    type: $type,
                    value: $value,
                    fallbackLabel: (string) ($rowField['receiptLabel'] ?? $rowField['label'] ?? $name),
                    receipt: $receipt,
                    currency: $currency,
                    sourceField: $sourceField,
                    group: $group,
                    itemTitle: $itemTitle,
                    sourceKey: $group->key . '.' . $name,
                );
            }
        }
    }

    /**
     * @param Config $config
     */
    private function addAnswer(
        array $config,
        string $type,
        mixed $value,
        string $fallbackLabel,
        PendingReceipt $receipt,
        Currency $currency,
        string $sourceField,
        ?PriceGroup $group = null,
        ?string $itemTitle = null,
        ?string $sourceKey = null,
    ): void {
        $price = $this->prices->of($type);
        if ($price === null) {
            return;
        }

        $label = (string) ($config['receiptLabel'] ?? $config['label'] ?? $fallbackLabel);
        $items = $price->priceItems($config, $value, $currency);

        foreach ($items as $item) {
            $cents = $item->totalCents();
            if ($cents <= 0) {
                continue;
            }
            $receipt->addTaxed($cents, $config, static fn (PricedAmount $amount): ReceiptLine => new ReceiptLine(
                label: $label,
                amountCents: $amount->grossCents,
                description: self::description($item->description, $label),
                groupKey: $group?->key,
                groupTitle: $group?->title,
                itemTitle: $itemTitle,
                vatParts: $amount->vatParts,
                quantity: $item->quantity,
                unitCents: $item->unitCents,
                unitIncludesVat: $amount->includesVat,
                sourceField: $sourceField,
                sourceKey: $sourceKey,
                sourceOption: $item->optionValue,
            ), $item->taxCategory, $item->supplyKind);
        }
    }

    /**
     * @param Config $config
     */
    private function addBasePrice(StepField $stepField, array $config, string $fallback, PendingReceipt $receipt, Currency $currency, ?PriceGroup $group = null): void
    {
        $baseCents = $currency->toMinor($stepField->getBasePrice());
        if ($baseCents <= 0) {
            return;
        }

        $sourceField = $stepField->getField()->getUuid();
        $receipt->addTaxed($baseCents, $config, static fn (PricedAmount $amount): ReceiptLine => new ReceiptLine(
            label: (string) ($config['receiptLabel'] ?? $config['label'] ?? $fallback),
            amountCents: $amount->grossCents,
            groupKey: $group?->key,
            groupTitle: $group?->title,
            vatParts: $amount->vatParts,
            unitCents: $baseCents,
            unitIncludesVat: $amount->includesVat,
            sourceField: $sourceField,
        ));
    }

    /**
     * The rows of a repeatable group in their order, ignoring anything that is not a numbered row.
     *
     * @param array<mixed> $value
     *
     * @return list<array<mixed>>
     */
    private static function rows(array $value): array
    {
        $rows = [];
        foreach ($value as $key => $row) {
            if (ctype_digit((string) $key) && \is_array($row)) {
                $rows[(int) $key] = $row;
            }
        }
        ksort($rows);

        return array_values($rows);
    }

    private static function isEmpty(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }

    /**
     * A choice whose answer reads like the field's own label ("Lunch" for the field "Lunch") adds nothing to it.
     */
    private static function description(?string $description, string $label): ?string
    {
        return $description === null || mb_strtolower(trim($description)) === mb_strtolower(trim($label)) ? null : $description;
    }
}
