<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Discount\Application\DiscountResolver;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\Receipt;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Form\Domain\Vat\DiscountVat;
use Yiggle\Hive\Ordering\Application\OrderLine\OrderLineSourceRegistry;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Pricing\Application\FieldType\FieldPriceRegistry;
use Yiggle\Hive\Shared\Domain\Money\ConvertsMoney;
use Yiggle\Hive\Tax\Application\CustomerTaxProfileReader;
use Yiggle\Hive\Tax\Application\DefaultSellerTaxProfile;
use Yiggle\Hive\Tax\Application\SellerTaxProfileInterface;
use Yiggle\Hive\Tax\Application\TaxRateResolver;
use Yiggle\Hive\Tax\Application\TaxRateResolverInterface;

/**
 * The receipt of a form for the given answers, always worked out on the server: the fixed amount, the price of every
 * visible question, the lines of the form's order line sources, then the discount.
 *
 * @internal
 */
final readonly class PriceCalculator implements PriceCalculatorInterface
{
    use ConvertsMoney;

    public const string LINE_SOURCE_PREFIX = 'line-source:';

    private LineVat $vat;

    private FieldPriceLines $fieldLines;

    public function __construct(
        private FieldPriceRegistry $prices,
        private ConditionEvaluatorInterface $conditionEvaluator,
        private DiscountResolver $discounts = new DiscountResolver(),
        private ?TranslatorInterface $translator = null,
        private ?FormPaymentSettingsRepositoryInterface $paymentSettings = null,
        TaxRateResolverInterface $taxRates = new TaxRateResolver(),
        SellerTaxProfileInterface $seller = new DefaultSellerTaxProfile(),
        ClockInterface $clock = new NativeClock(),
        private CustomerTaxProfileReader $customers = new CustomerTaxProfileReader(),
        private OrderLineSourceRegistry $lineSources = new OrderLineSourceRegistry(),
    ) {
        $this->vat = new LineVat($taxRates, $seller, $clock);
        $this->fieldLines = new FieldPriceLines($prices, $this->vat);
    }

    #[\Override]
    public function pricesFieldType(string $fieldType): bool
    {
        return $this->prices->prices($fieldType);
    }

    #[\Override]
    public function getReceipt(FormInterface $form, array $submittedData): ReceiptInterface
    {
        $visibility = $this->conditionEvaluator->visibleFields($form, $submittedData);
        $submittedData = $visibility->filter($submittedData);
        $settings = $this->paymentSettings?->settingsFor($form) ?? new PaymentSettings();
        $buyer = new TaxBuyer($this->customers->read($form, $settings, $submittedData), $settings->getSupplyKind());
        $receipt = new ReceiptLines();

        $fixedCents = $this->eurosToCents($settings->getFixedAmount());
        if ($fixedCents > 0) {
            $receipt->add(new ReceiptLine($form->getTitle(), $fixedCents));
        }

        foreach ($form->getSteps() as $step) {
            $stepData = $submittedData[$step->getUuid()] ?? null;
            if (! \is_array($stepData)) {
                continue;
            }
            foreach ($step->getStepFields() as $stepField) {
                $name = $stepField->getField()->getName();
                if ($visibility->isVisible($step->getUuid(), $name)) {
                    $this->fieldLines->add($stepField, $stepData[$name] ?? null, $receipt, $buyer);
                }
            }
        }

        $this->addSourceLines($form, $settings->getCurrency(), $receipt, $buyer);
        $this->addDiscount($form, $submittedData, $receipt);

        return new Receipt($receipt->lines(), $receipt->totalCents(), $settings->getCurrency());
    }

    /**
     * Lines from the order line sources of the form's kind, priced like an option: the unit price as entered, VAT
     * from the line's own tax category.
     */
    private function addSourceLines(FormInterface $form, string $currency, ReceiptLines $receipt, TaxBuyer $buyer): void
    {
        foreach ($this->lineSources->linesFor($form, $currency) as $key => $sourceLines) {
            foreach ($sourceLines as $line) {
                $amount = $this->vat->apply($line->totalCents(), [], $buyer, $line->taxCategory, $line->supplyKind);
                $receipt->add(new ReceiptLine(
                    label: $line->label,
                    amountCents: $amount->grossCents,
                    description: $line->description,
                    vatParts: $amount->vatParts,
                    quantity: $line->quantity,
                    unitCents: $line->unitCents,
                    unitIncludesVat: $amount->includesVat,
                    sourceKey: self::LINE_SOURCE_PREFIX . $key,
                    itemReference: $line->itemReference,
                ));
            }
        }
    }

    /**
     * @param array<string, mixed> $answers
     */
    private function addDiscount(FormInterface $form, array $answers, ReceiptLines $receipt): void
    {
        $discount = $this->discounts->resolve($form, $answers);
        $totalCents = $receipt->totalCents();
        $discountCents = $discount?->amountFor($totalCents) ?? 0;
        if ($discount === null || $discountCents <= 0) {
            return;
        }

        $label = $this->translator?->trans('yiggle_hive.commerce.receipt.discount', [
            '%code%' => $discount->code,
        ], 'yiggle_hive') ?? 'Discount ' . $discount->code;
        $receipt->add(new ReceiptLine($label, -$discountCents, vatParts: DiscountVat::parts($receipt->lines(), $discountCents, $totalCents), discountCode: $discount->code));
    }
}
