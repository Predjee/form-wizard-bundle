<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Discount\Application\DiscountResolver;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\Receipt;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptView;
use Yiggle\Hive\Form\Domain\Vat\DiscountVat;
use Yiggle\Hive\Ordering\Application\OrderLine\OrderLineSourceRegistry;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Pricing\Application\FieldType\FieldPriceRegistry;
use Yiggle\Hive\Shared\Domain\Money\Currency;
use Yiggle\Hive\Tax\Application\CustomerTaxProfileReader;
use Yiggle\Hive\Tax\Application\FormSales;
use Yiggle\Hive\Tax\Application\Regime\TaxQuoter;
use Yiggle\Hive\Tax\Application\Sales;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;

/**
 * The receipt of a form for the given answers, always worked out on the server: the fixed amount, the price of every
 * visible question, the lines of the form's order line sources, then the discount.
 *
 * @internal
 */
final readonly class PriceCalculator implements PriceCalculatorInterface
{
    public const string LINE_SOURCE_PREFIX = 'line-source:';

    private FieldPriceLines $fieldLines;

    private CustomerTaxProfileReader $customers;

    public function __construct(
        private FieldPriceRegistry $prices,
        private ConditionEvaluatorInterface $conditionEvaluator,
        private DiscountResolver $discounts = new DiscountResolver(),
        private ?TranslatorInterface $translator = null,
        private ?FormPaymentSettingsRepositoryInterface $paymentSettings = null,
        private TaxQuoter $taxes = new TaxQuoter(),
        ?CustomerTaxProfileReader $customers = null,
        private OrderLineSourceRegistry $lineSources = new OrderLineSourceRegistry(),
        private ?FormSales $sales = null,
    ) {
        $this->fieldLines = new FieldPriceLines($prices);
        $this->customers = $customers ?? new CustomerTaxProfileReader($this->taxes);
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
        $pending = new PendingReceipt();

        $currency = Currency::of($settings->getCurrency());
        $fixedMinor = $currency->toMinor($settings->getFixedAmount());
        if ($fixedMinor > 0) {
            $pending->add(new ReceiptLine($form->getTitle(), $fixedMinor));
        }

        foreach ($form->getSteps() as $step) {
            $stepData = $submittedData[$step->getUuid()] ?? null;
            if (! \is_array($stepData)) {
                continue;
            }
            foreach ($step->getStepFields() as $stepField) {
                $name = $stepField->getField()->getName();
                if ($visibility->isVisible($step->getUuid(), $name)) {
                    $this->fieldLines->add($stepField, $stepData[$name] ?? null, $pending, $currency);
                }
            }
        }

        $this->addSourceLines($form, $settings->getCurrency(), $pending);
        $customer = null;
        $receipt = $pending->price($this->taxes, function () use ($form, $submittedData, &$customer): CustomerTaxProfile {
            return $customer = $this->customers->read($form, $this->sales?->of($form) ?? new Sales(), $submittedData);
        });
        $this->addDiscount($form, $submittedData, $receipt);

        return new Receipt($receipt->lines(), $receipt->totalMinor(), $settings->getCurrency(), ReceiptView::forBuyer($customer->business ?? false));
    }

    /**
     * Lines from the order line sources of the form's kind, priced like an option: the unit price as entered, tax
     * from the line's own tax category.
     */
    private function addSourceLines(FormInterface $form, string $currency, PendingReceipt $receipt): void
    {
        foreach ($this->lineSources->linesFor($form, $currency) as $key => $sourceLines) {
            foreach ($sourceLines as $line) {
                $receipt->addTaxed($line->totalMinor(), [], static fn (PricedAmount $amount): ReceiptLine => new ReceiptLine(
                    label: $line->label,
                    amountMinor: $amount->grossMinor,
                    description: $line->description,
                    vatParts: $amount->vatParts,
                    quantity: $line->quantity,
                    unitMinor: $line->unitMinor,
                    unitIncludesVat: $amount->includesVat,
                    sourceKey: self::LINE_SOURCE_PREFIX . $key,
                    itemReference: $line->itemReference,
                ), $line->taxCategory, $line->supplyKind);
            }
        }
    }

    /**
     * @param array<string, mixed> $answers
     */
    private function addDiscount(FormInterface $form, array $answers, ReceiptLines $receipt): void
    {
        $discount = $this->discounts->resolve($form, $answers);
        $totalMinor = $receipt->totalMinor();
        $discountMinor = $discount?->amountFor($totalMinor) ?? 0;
        if ($discount === null || $discountMinor <= 0) {
            return;
        }

        $label = $this->translator?->trans('yiggle_hive.commerce.receipt.discount', [
            '%code%' => $discount->code,
        ], 'yiggle_hive') ?? 'Discount ' . $discount->code;
        $receipt->add(new ReceiptLine($label, -$discountMinor, vatParts: DiscountVat::parts($receipt->lines(), $discountMinor, $totalMinor), discountCode: $discount->code));
    }
}
