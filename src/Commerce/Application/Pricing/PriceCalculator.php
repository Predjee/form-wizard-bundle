<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Pricing;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Commerce\Application\Discount\DiscountResolver;
use Yiggle\Hive\Commerce\Application\OrderLine\OrderLineSourceRegistry;
use Yiggle\Hive\Commerce\Application\Tax\CustomerTaxProfileReader;
use Yiggle\Hive\Commerce\Application\Tax\DefaultSellerTaxProfile;
use Yiggle\Hive\Commerce\Application\Tax\SellerTaxProfileInterface;
use Yiggle\Hive\Commerce\Application\Tax\TaxQuestion;
use Yiggle\Hive\Commerce\Application\Tax\TaxRateResolver;
use Yiggle\Hive\Commerce\Application\Tax\TaxRateResolverInterface;
use Yiggle\Hive\Commerce\Domain\Model\PaymentSettings;
use Yiggle\Hive\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\FieldType\ItemizedPriceFieldTypeHandlerInterface;
use Yiggle\Hive\Form\Domain\FieldType\PriceAwareFieldTypeHandlerInterface;
use Yiggle\Hive\Form\Domain\FieldType\PriceItem;
use Yiggle\Hive\Form\Domain\FieldType\WizardFieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Form\Domain\Receipt\WizardReceipt;
use Yiggle\Hive\Form\Domain\Receipt\WizardReceiptInterface;
use Yiggle\Hive\Form\Domain\Vat\DiscountVat;
use Yiggle\Hive\Form\Domain\Vat\VatPart;
use Yiggle\Hive\Shared\Domain\Money\ConvertsMoney;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Types;

/**
 * @internal Calculates wizard pricing during submission processing.
 *           This class is internal to the bundle.
 * @phpstan-import-type Config from Types
 */
final readonly class PriceCalculator implements PriceCalculatorInterface
{
    use ConvertsMoney;

    public const string LINE_SOURCE_PREFIX = 'line-source:';

    public function __construct(
        private WizardFieldTypeRegistryInterface $registry,
        private ConditionEvaluatorInterface $conditionEvaluator,
        private DiscountResolver $discounts = new DiscountResolver(),
        private ?TranslatorInterface $translator = null,
        private ?FormPaymentSettingsRepositoryInterface $paymentSettings = null,
        private TaxRateResolverInterface $taxRates = new TaxRateResolver(),
        private SellerTaxProfileInterface $seller = new DefaultSellerTaxProfile(),
        private ClockInterface $clock = new NativeClock(),
        private CustomerTaxProfileReader $customers = new CustomerTaxProfileReader(),
        private OrderLineSourceRegistry $lineSources = new OrderLineSourceRegistry(),
    ) {
    }

    public function getReceipt(WizardFormInterface $form, array $submittedData): WizardReceiptInterface
    {
        $visibility = $this->conditionEvaluator->visibleFields($form, $submittedData);
        $submittedData = $visibility->filter($submittedData);
        $lines = [];
        $settings = $this->paymentSettings?->settingsFor($form) ?? new PaymentSettings();
        $totalCents = $this->eurosToCents($settings->getFixedAmount());
        $buyer = new TaxBuyer($this->customers->read($form, $settings, $submittedData), $settings->getSupplyKind());

        if ($totalCents > 0) {
            $lines[] = new ReceiptLine($form->getTitle(), $totalCents);
        }

        foreach ($form->getSteps() as $step) {
            $stepUuid = $step->getUuid();
            $stepData = $submittedData[$stepUuid] ?? null;

            if (! is_array($stepData)) {
                continue;
            }

            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                $fieldName = $field->getName();
                if (! $visibility->isVisible($stepUuid, $fieldName)) {
                    continue;
                }
                $fallback = $field->getLabel() ?? $fieldName;
                $config = $field->getConfig();
                $typeKey = $field->getType();

                $value = $stepData[$fieldName] ?? null;

                if ($this->isEmptyValue($value)) {
                    $this->addBasePrice($stepField, $config, $fallback, $lines, $totalCents, $buyer);
                    continue;
                }

                if ($typeKey === 'wizard_repeatable_group') {
                    $groupTitle = (string) ($config['receiptLabel'] ?? $config['label'] ?? $fallback);
                    $groupKey = $fieldName;

                    $this->consumeRepeatableGroup(
                        groupKey: $groupKey,
                        groupTitle: $groupTitle,
                        groupConfig: $config,
                        groupValue: $value,
                        lines: $lines,
                        totalCents: $totalCents,
                        buyer: $buyer,
                        sourceField: $field->getUuid(),
                    );

                    $this->addBasePrice($stepField, $config, $fallback, $lines, $totalCents, $buyer, $groupKey, $groupTitle);
                    continue;
                }

                if (! $this->registry->has($typeKey)) {
                    $this->addBasePrice($stepField, $config, $fallback, $lines, $totalCents, $buyer);
                    continue;
                }

                $this->consumeSingleField(
                    config: $config,
                    typeKey: $typeKey,
                    value: $value,
                    fallbackLabel: $fallback,
                    lines: $lines,
                    totalCents: $totalCents,
                    buyer: $buyer,
                    groupKey: null,
                    groupTitle: null,
                    itemTitle: null,
                    sourceField: $field->getUuid(),
                    sourceKey: null,
                );

                $this->addBasePrice($stepField, $config, $fallback, $lines, $totalCents, $buyer);
            }
        }

        $this->addSourceLines($form, $settings->getCurrency(), $lines, $totalCents, $buyer);

        $discount = $this->discounts->resolve($form, $submittedData);
        $discountCents = $discount?->amountFor($totalCents) ?? 0;
        if ($discount !== null && $discountCents > 0) {
            $label = $this->translator?->trans('yiggle_hive.commerce.receipt.discount', [
                '%code%' => $discount->code,
            ], 'yiggle_hive') ?? 'Discount ' . $discount->code;
            $lines[] = new ReceiptLine($label, -$discountCents, vatParts: DiscountVat::parts($lines, $discountCents, $totalCents), discountCode: $discount->code);
            $totalCents -= $discountCents;
        }

        return new WizardReceipt($lines, $totalCents, $settings->getCurrency());
    }

    /**
     * @param Config $groupConfig
     * @param list<ReceiptLine> $lines
     */
    private function consumeRepeatableGroup(
        string $groupKey,
        string $groupTitle,
        array $groupConfig,
        mixed $groupValue,
        array &$lines,
        int &$totalCents,
        TaxBuyer $buyer,
        string $sourceField,
    ): void {
        if (! is_array($groupValue)) {
            return;
        }

        $rowFields = $groupConfig['rowFields'] ?? [];
        if (! is_array($rowFields) || $rowFields === []) {
            return;
        }

        $rows = [];
        foreach ($groupValue as $k => $v) {
            if (ctype_digit((string) $k) && is_array($v)) {
                $rows[(int) $k] = $v;
            }
        }
        ksort($rows);
        $rows = array_values($rows);

        foreach ($rows as $idx => $row) {
            $rowNr = $idx + 1;
            $itemTitle = (string) ($groupConfig['rowLabel'] ?? ('# ' . $rowNr));

            foreach ($rowFields as $rowFieldConfig) {
                if (! is_array($rowFieldConfig)) {
                    continue;
                }

                $subType = (string) ($rowFieldConfig['type'] ?? '');
                $subName = (string) ($rowFieldConfig['name'] ?? '');

                if ($subType === '' || $subName === '') {
                    continue;
                }

                $subValue = $row[$subName] ?? null;
                if ($this->isEmptyValue($subValue)) {
                    continue;
                }

                if ($subType === 'wizard_repeatable_group') {
                    $nestedTitle = (string) ($rowFieldConfig['receiptLabel'] ?? $rowFieldConfig['label'] ?? $subName);
                    $nestedKey = $groupKey . '.' . $subName;

                    $this->consumeRepeatableGroup(
                        groupKey: $nestedKey,
                        groupTitle: $nestedTitle,
                        groupConfig: $rowFieldConfig,
                        groupValue: $subValue,
                        lines: $lines,
                        totalCents: $totalCents,
                        buyer: $buyer,
                        sourceField: $sourceField,
                    );
                    continue;
                }

                if (! $this->registry->has($subType)) {
                    continue;
                }

                $fallbackLabel = (string) ($rowFieldConfig['receiptLabel'] ?? $rowFieldConfig['label'] ?? $subName);

                $this->consumeSingleField(
                    config: $rowFieldConfig,
                    typeKey: $subType,
                    value: $subValue,
                    fallbackLabel: $fallbackLabel,
                    lines: $lines,
                    totalCents: $totalCents,
                    buyer: $buyer,
                    groupKey: $groupKey,
                    groupTitle: $groupTitle,
                    itemTitle: $itemTitle,
                    sourceField: $sourceField,
                    sourceKey: $groupKey . '.' . $subName,
                );
            }
        }
    }

    /**
     * @param Config $config
     * @param list<ReceiptLine> $lines
     */
    private function consumeSingleField(
        array $config,
        string $typeKey,
        mixed $value,
        string $fallbackLabel,
        array &$lines,
        int &$totalCents,
        TaxBuyer $buyer,
        ?string $groupKey,
        ?string $groupTitle,
        ?string $itemTitle,
        string $sourceField,
        ?string $sourceKey,
    ): void {
        $handler = $this->registry->get($typeKey);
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
            [$gross, $vatParts, $includesVat] = $this->withVat($cents, $config, $buyer, $item->taxCategory, $item->supplyKind);
            $totalCents += $gross;

            $lines[] = new ReceiptLine(
                label: $label,
                amountCents: $gross,
                description: self::description($item->description, $label),
                groupKey: $groupKey,
                groupTitle: $groupTitle,
                itemTitle: $itemTitle,
                vatParts: $vatParts,
                quantity: $item->quantity,
                unitCents: $item->unitCents,
                unitIncludesVat: $includesVat,
                sourceField: $sourceField,
                sourceKey: $sourceKey,
                sourceOption: $item->optionValue,
            );
        }
    }

    /**
     * @param Config $config
     * @param list<ReceiptLine> $lines
     */
    private function addBasePrice(
        WizardStepField $stepField,
        array $config,
        string $fallback,
        array &$lines,
        int &$totalCents,
        TaxBuyer $buyer,
        ?string $groupKey = null,
        ?string $groupTitle = null
    ): void {
        $base = $stepField->getBasePrice();
        $baseCents = $this->eurosToCents($base);

        if ($baseCents > 0) {
            [$gross, $vatParts, $includesVat] = $this->withVat($baseCents, $config, $buyer);
            $totalCents += $gross;

            $label = (string) ($config['receiptLabel'] ?? $config['label'] ?? $fallback);
            $lines[] = new ReceiptLine(
                label: $label,
                amountCents: $gross,
                groupKey: $groupKey,
                groupTitle: $groupTitle,
                vatParts: $vatParts,
                unitCents: $baseCents,
                unitIncludesVat: $includesVat,
                sourceField: $stepField->getField()->getUuid(),
            );
        }
    }

    /**
     * Lines from the order line sources of the form's kind, priced like an option: the unit price as entered, VAT
     * from the line's own tax category.
     *
     * @param list<ReceiptLine> $lines
     */
    private function addSourceLines(WizardFormInterface $form, string $currency, array &$lines, int &$totalCents, TaxBuyer $buyer): void
    {
        foreach ($this->lineSources->linesFor($form, $currency) as $key => $sourceLines) {
            foreach ($sourceLines as $line) {
                [$gross, $vatParts, $includesVat] = $this->withVat($line->totalCents(), [], $buyer, $line->taxCategory, $line->supplyKind);
                $totalCents += $gross;

                $lines[] = new ReceiptLine(
                    label: $line->label,
                    amountCents: $gross,
                    description: $line->description,
                    vatParts: $vatParts,
                    quantity: $line->quantity,
                    unitCents: $line->unitCents,
                    unitIncludesVat: $includesVat,
                    sourceKey: self::LINE_SOURCE_PREFIX . $key,
                    itemReference: $line->itemReference,
                );
            }
        }
    }

    /**
     * The amount the customer pays for a price, the VAT in it when the field has a rate, and whether the entered
     * price already includes that VAT. An item's own tax category comes before the field's, its own supply kind before
     * the form's.
     *
     * @param Config $config
     * @return array{0: int, 1: list<VatPart>, 2: bool}
     */
    private function withVat(int $cents, array $config, TaxBuyer $buyer, ?TaxCategory $itemCategory = null, ?SupplyKind $itemSupplyKind = null): array
    {
        $category = $itemCategory ?? TaxCategory::fromConfig($config['vatRate'] ?? null);
        if ($category === null) {
            return [$cents, [], true];
        }

        $includesVat = ($config['pricesExcludeVat'] ?? false) !== true;
        $decision = $this->taxRates->decide(new TaxQuestion(
            category: $category,
            sellerCountry: $this->seller->getCountry(),
            date: $this->clock->now(),
            sellerChargesVat: $this->seller->chargesVat(),
            customerCountry: $buyer->customer->country,
            business: $buyer->customer->business,
            validVatNumber: $buyer->customer->hasValidVatNumber(),
            supplyKind: $itemSupplyKind ?? $buyer->supplyKind,
            sellerAboveEuThreshold: $this->seller->isAboveEuThreshold(),
        ));
        $part = VatPart::forLine($decision, $cents, $includesVat);

        return [$part->grossCents, [$part], $includesVat];
    }

    private function isEmptyValue(mixed $value): bool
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
