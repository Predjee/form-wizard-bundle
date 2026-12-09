<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Pricing;

use Yiggle\Hive\Form\Domain\FieldType\ItemizedPriceFieldTypeHandlerInterface;
use Yiggle\Hive\Form\Domain\FieldType\PriceAwareFieldTypeHandlerInterface;
use Yiggle\Hive\Form\Domain\FieldType\PriceItem;
use Yiggle\Hive\Form\Domain\FieldType\WizardFieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Shared\Domain\Money\ConvertsMoney;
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
    use ConvertsMoney;

    private const string REPEATABLE_GROUP = 'wizard_repeatable_group';

    public function __construct(
        private WizardFieldTypeRegistryInterface $registry,
        private LineVat $vat,
    ) {
    }

    public function add(WizardStepField $stepField, mixed $value, ReceiptLines $receipt, TaxBuyer $buyer): void
    {
        $field = $stepField->getField();
        $name = $field->getName();
        $fallback = $field->getLabel() ?? $name;
        $config = $field->getConfig();
        $type = $field->getType();

        if (self::isEmpty($value)) {
            $this->addBasePrice($stepField, $config, $fallback, $receipt, $buyer);

            return;
        }

        if ($type === self::REPEATABLE_GROUP) {
            $group = new PriceGroup($name, (string) ($config['receiptLabel'] ?? $config['label'] ?? $fallback));
            $this->addGroup($group, $config, $value, $receipt, $buyer, $field->getUuid());
            $this->addBasePrice($stepField, $config, $fallback, $receipt, $buyer, $group);

            return;
        }

        if ($this->registry->has($type)) {
            $this->addAnswer($config, $type, $value, $fallback, $receipt, $buyer, $field->getUuid());
        }
        $this->addBasePrice($stepField, $config, $fallback, $receipt, $buyer);
    }

    /**
     * @param Config $groupConfig
     */
    private function addGroup(PriceGroup $group, array $groupConfig, mixed $groupValue, ReceiptLines $receipt, TaxBuyer $buyer, string $sourceField): void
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
                    $this->addGroup($nested, $rowField, $value, $receipt, $buyer, $sourceField);
                    continue;
                }
                if (! $this->registry->has($type)) {
                    continue;
                }

                $this->addAnswer(
                    config: $rowField,
                    type: $type,
                    value: $value,
                    fallbackLabel: (string) ($rowField['receiptLabel'] ?? $rowField['label'] ?? $name),
                    receipt: $receipt,
                    buyer: $buyer,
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
        ReceiptLines $receipt,
        TaxBuyer $buyer,
        string $sourceField,
        ?PriceGroup $group = null,
        ?string $itemTitle = null,
        ?string $sourceKey = null,
    ): void {
        $handler = $this->registry->get($type);
        if (! $handler instanceof PriceAwareFieldTypeHandlerInterface) {
            return;
        }

        $label = (string) ($config['receiptLabel'] ?? $config['label'] ?? $fallbackLabel);
        $items = $handler instanceof ItemizedPriceFieldTypeHandlerInterface
            ? $handler->priceItems($config, $value)
            : [new PriceItem(1, max(0, $handler->calculatePriceInCents($config, $value)), description: $handler->getReceiptDescription($config, $value))];

        foreach ($items as $item) {
            $cents = $item->totalCents();
            if ($cents <= 0) {
                continue;
            }
            $amount = $this->vat->apply($cents, $config, $buyer, $item->taxCategory, $item->supplyKind);

            $receipt->add(new ReceiptLine(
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
            ));
        }
    }

    /**
     * @param Config $config
     */
    private function addBasePrice(WizardStepField $stepField, array $config, string $fallback, ReceiptLines $receipt, TaxBuyer $buyer, ?PriceGroup $group = null): void
    {
        $baseCents = $this->eurosToCents($stepField->getBasePrice());
        if ($baseCents <= 0) {
            return;
        }

        $amount = $this->vat->apply($baseCents, $config, $buyer);
        $receipt->add(new ReceiptLine(
            label: (string) ($config['receiptLabel'] ?? $config['label'] ?? $fallback),
            amountCents: $amount->grossCents,
            groupKey: $group?->key,
            groupTitle: $group?->title,
            vatParts: $amount->vatParts,
            unitCents: $baseCents,
            unitIncludesVat: $amount->includesVat,
            sourceField: $stepField->getField()->getUuid(),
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
