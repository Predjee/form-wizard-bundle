<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Pricing;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Discount\DiscountResolver;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\PriceAwareFieldTypeHandlerInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\ReceiptAwareFieldTypeHandlerInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\WizardFieldTypeRegistryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepFieldInterface;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\ReceiptLine;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceipt;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceiptInterface;
use Yiggle\FormWizardBundle\Form\Domain\Vat\VatPart;
use Yiggle\FormWizardBundle\Form\Domain\Vat\VatRate;
use Yiggle\FormWizardBundle\Shared\Domain\Money\ConvertsMoney;
use Yiggle\FormWizardBundle\Tools\PHPStan\Types;

/**
 * @internal Calculates wizard pricing during submission processing.
 *           This class is internal to the bundle.
 * @phpstan-import-type Config from Types
 */
final readonly class PriceCalculator implements PriceCalculatorInterface
{
    use ConvertsMoney;

    public function __construct(
        private WizardFieldTypeRegistryInterface $registry,
        private ConditionEvaluatorInterface $conditionEvaluator,
        private DiscountResolver $discounts = new DiscountResolver(),
        private ?TranslatorInterface $translator = null,
        private ?FormPaymentSettingsRepositoryInterface $paymentSettings = null,
    ) {
    }

    public function getReceipt(WizardFormInterface $form, array $submittedData): WizardReceiptInterface
    {
        $visibility = $this->conditionEvaluator->visibleFields($form, $submittedData);
        $submittedData = $visibility->filter($submittedData);
        $lines = [];
        $settings = $this->paymentSettings?->settingsFor($form) ?? new PaymentSettings();
        $totalCents = $this->eurosToCents($settings->getFixedAmount());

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
                $fallback = $field->getLabel();
                $config = $field->getConfig();
                $typeKey = $field->getType();

                $value = $stepData[$fieldName] ?? null;

                if ($this->isEmptyValue($value)) {
                    $this->addBasePrice($stepField, $config, $fallback, $lines, $totalCents);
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
                    );

                    $this->addBasePrice($stepField, $config, $fallback, $lines, $totalCents, $groupKey, $groupTitle);
                    continue;
                }

                if (! $this->registry->has($typeKey)) {
                    $this->addBasePrice($stepField, $config, $fallback, $lines, $totalCents);
                    continue;
                }

                $this->consumeSingleField(
                    config: $config,
                    typeKey: $typeKey,
                    value: $value,
                    fallbackLabel: $fallback,
                    lines: $lines,
                    totalCents: $totalCents,
                    groupKey: null,
                    groupTitle: null,
                    itemTitle: null,
                );

                $this->addBasePrice($stepField, $config, $fallback, $lines, $totalCents);
            }
        }

        $discount = $this->discounts->resolve($form, $submittedData);
        $discountCents = $discount?->amountFor($totalCents) ?? 0;
        if ($discount !== null && $discountCents > 0) {
            $label = $this->translator?->trans('yiggle_form_wizard.wizard.receipt.discount', [
                '%code%' => $discount->code,
            ], 'yiggle_form_wizard') ?? 'Discount ' . $discount->code;
            $lines[] = new ReceiptLine($label, -$discountCents, vatParts: $this->discountVat($lines, $discountCents, $totalCents));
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
        int &$totalCents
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
                        totalCents: $totalCents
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
                    groupKey: $groupKey,
                    groupTitle: $groupTitle,
                    itemTitle: $itemTitle,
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
        ?string $groupKey,
        ?string $groupTitle,
        ?string $itemTitle,
    ): void {
        $handler = $this->registry->get($typeKey);

        $label = (string) ($config['receiptLabel'] ?? $config['label'] ?? $fallbackLabel);

        $description = ($handler instanceof ReceiptAwareFieldTypeHandlerInterface)
            ? $handler->getReceiptDescription($config, $value)
            : null;

        if ($handler instanceof PriceAwareFieldTypeHandlerInterface) {
            $cents = $handler->calculatePriceInCents($config, $value);

            if ($cents > 0) {
                [$gross, $vatParts] = $this->withVat($cents, $config);
                $totalCents += $gross;

                $lines[] = new ReceiptLine(
                    label: $label,
                    amountCents: $gross,
                    description: $description,
                    groupKey: $groupKey,
                    groupTitle: $groupTitle,
                    itemTitle: $itemTitle,
                    vatParts: $vatParts,
                );
            }
        }
    }

    /**
     * @param Config $config
     * @param list<ReceiptLine> $lines
     */
    private function addBasePrice(
        WizardStepFieldInterface $stepField,
        array $config,
        string $fallback,
        array &$lines,
        int &$totalCents,
        ?string $groupKey = null,
        ?string $groupTitle = null
    ): void {
        $base = $stepField->getBasePrice();
        $baseCents = $this->eurosToCents($base);

        if ($baseCents > 0) {
            [$gross, $vatParts] = $this->withVat($baseCents, $config);
            $totalCents += $gross;

            $label = (string) ($config['receiptLabel'] ?? $config['label'] ?? $fallback);
            $lines[] = new ReceiptLine(
                label: $label,
                amountCents: $gross,
                groupKey: $groupKey,
                groupTitle: $groupTitle,
                vatParts: $vatParts,
            );
        }
    }

    /**
     * The amount the customer pays for a price, and the VAT in it when the field has a rate.
     *
     * @param Config $config
     * @return array{0: int, 1: list<VatPart>}
     */
    private function withVat(int $cents, array $config): array
    {
        $rate = VatRate::tryFrom(\is_scalar($config['vatRate'] ?? null) ? (string) $config['vatRate'] : '');
        if ($rate === null) {
            return [$cents, []];
        }

        $part = VatPart::forLine($rate, $cents, ($config['pricesExcludeVat'] ?? false) !== true);

        return [$part->grossCents, [$part]];
    }

    /**
     * A discount lowers every VAT rate in proportion to its share of the total; the last rate takes the rounding rest.
     *
     * @param list<ReceiptLine> $lines
     * @return list<VatPart>
     */
    private function discountVat(array $lines, int $discountCents, int $totalCents): array
    {
        $grossPerRate = [];
        foreach ($lines as $line) {
            foreach ($line->vatParts as $part) {
                $grossPerRate[$part->rate->value] = ($grossPerRate[$part->rate->value] ?? 0) + $part->grossCents;
            }
        }
        if ($grossPerRate === [] || $totalCents <= 0) {
            return [];
        }

        $parts = [];
        $assigned = 0;
        $last = array_key_last($grossPerRate);
        foreach ($grossPerRate as $rate => $gross) {
            $share = $rate === $last
                ? (int) round($discountCents * array_sum($grossPerRate) / $totalCents) - $assigned
                : intdiv($discountCents * $gross + intdiv($totalCents, 2), $totalCents);
            $assigned += $share;
            $part = VatPart::forLine(VatRate::from((string) $rate), $share, true);
            $parts[] = new VatPart($part->rate, -$part->grossCents, -$part->vatCents);
        }

        return $parts;
    }

    private function isEmptyValue(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }
}
