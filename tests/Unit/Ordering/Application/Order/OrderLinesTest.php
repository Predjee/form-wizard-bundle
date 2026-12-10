<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Ordering\Application\Order;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Discount\Application\DiscountResolver;
use Yiggle\Hive\Discount\Domain\Model\AppliedDiscount;
use Yiggle\Hive\Discount\Domain\Model\DiscountType;
use Yiggle\Hive\Form\Application\Condition\ConditionEvaluator;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Form\Domain\Vat\VatPart;
use Yiggle\Hive\Ordering\Application\Order\OrderLineFactory;
use Yiggle\Hive\Ordering\Application\Order\OrderReceipt;
use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Ordering\Domain\Model\OrderLine;
use Yiggle\Hive\Ordering\Domain\Model\OrderLineKind;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Pricing\Application\PriceCalculator;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Pricing\FieldPrices;
use Yiggle\Hive\Tests\Support\Tax\EuVatTaxes;

/**
 * Order lines are the receipt, stored: rebuilding the receipt from them gives the same lines, VAT and total.
 */
final class OrderLinesTest extends TestCase
{
    private InMemoryFormPaymentSettings $paymentSettings;

    #[\Override]
    protected function setUp(): void
    {
        $this->paymentSettings = new InMemoryFormPaymentSettings();
    }

    public function testPriceFieldsQuantitiesAndOptionsBecomeLinesWithTheirSource(): void
    {
        $receipt = $this->receipt([
            'tickets' => '3',
            'meals' => ['veg', 'fish'],
            'shirt' => '1',
        ]);
        $lines = $this->roundTrip($receipt);

        self::assertSame([
            [OrderLineKind::Item, 3, 1500, 4500, 'tickets-field', null],
            [OrderLineKind::Item, 1, 1210, 1210, 'meals-field', 'veg'],
            [OrderLineKind::Item, 1, 1000, 1000, 'meals-field', 'fish'],
            [OrderLineKind::Item, 1, 1250, 1363, 'shirt-field', null],
        ], array_map(static fn (OrderLine $line): array => [
            $line->getKind(),
            $line->getQuantity(),
            $line->getUnitPriceMinor(),
            $line->getGrossMinor(),
            $line->getSourceField(),
            $line->getSourceOption(),
        ], $lines));
        self::assertTrue($lines[1]->isUnitPriceIncludingTax());
        self::assertFalse($lines[3]->isUnitPriceIncludingTax());
    }

    public function testAnAnswerThatRepeatsTheFieldLabelIsNoDescription(): void
    {
        $receipt = $this->receipt([
            'meals' => ['veg', 'plain'],
        ]);

        self::assertSame([
            ['Meals', 'Vegetarian'],
            ['Meals', null],
        ], array_map(
            static fn (ReceiptLine $line): array => [$line->label, $line->description],
            $receipt->getLines(),
        ));
    }

    public function testRepeatableGroupRowsKeepTheirGroupAndSubFieldPath(): void
    {
        $lines = $this->roundTrip($this->receipt([
            'people' => [
                [
                    'lunch' => '1',
                ],
                [
                    'lunch' => '1',
                ],
            ],
        ]));

        self::assertCount(2, $lines);
        self::assertSame(['people-field', 'people.lunch', 'people', '# 1'], [$lines[0]->getSourceField(), $lines[0]->getSourceKey(), $lines[0]->getGroupKey(), $lines[0]->getItemTitle()]);
        self::assertSame(750, $lines[1]->getGrossMinor());
    }

    public function testRoundingIsTheReceiptsPerLineRounding(): void
    {
        $lines = $this->roundTrip($this->receipt([
            'meals' => ['veg', 'fish'],
            'shirt' => '1',
        ]));

        $standard = new TaxDecision(TaxCategory::Standard, 210000, TaxJurisdiction::country('NL'), TaxScheme::Origin, SupplyKind::Admission, 'vat');
        $reduced = new TaxDecision(TaxCategory::Reduced, 90000, TaxJurisdiction::country('NL'), TaxScheme::Origin, SupplyKind::Admission, 'vat');
        foreach ([[$standard, 1210, true], [$standard, 1000, true], [$reduced, 1250, false]] as $index => [$rate, $price, $includesVat]) {
            $expected = VatPart::forLine($rate, $price, $includesVat);
            self::assertSame([$expected->grossMinor, $expected->vatMinor, $expected->netMinor()], [$lines[$index]->getGrossMinor(), $lines[$index]->getTaxMinor(), $lines[$index]->getNetMinor()]);
            self::assertEquals($rate, $lines[$index]->getTaxDecision());
        }
    }

    /**
     * @return iterable<string, array{AppliedDiscount}>
     */
    public static function discounts(): iterable
    {
        yield 'percentage' => [new AppliedDiscount('HALF', DiscountType::Percentage, 33)];
        yield 'fixed' => [new AppliedDiscount('TEN', DiscountType::Fixed, 1000)];
        yield 'code from a series' => [new AppliedDiscount('SERIES-7K2', DiscountType::Fixed, 333, 'holder')];
        yield 'more than the total' => [new AppliedDiscount('ALL', DiscountType::Fixed, 99_999)];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('discounts')]
    public function testDiscountIsALinePerRateAndItsSharesAddUp(AppliedDiscount $discount): void
    {
        $receipt = $this->receipt([
            'tickets' => '2',
            'meals' => ['veg'],
            'shirt' => '1',
        ], $discount);
        $lines = $this->roundTrip($receipt);

        $discountLines = array_values(array_filter($lines, static fn (OrderLine $line): bool => $line->getKind() === OrderLineKind::Discount));
        self::assertNotSame([], $discountLines);
        $discountMinor = -array_sum(array_map(static fn (OrderLine $line): int => $line->getGrossMinor(), $discountLines));
        $shares = array_sum(array_map(static fn (OrderLine $line): int => $line->getDiscountShareMinor(), $lines));
        self::assertSame($discountMinor, $shares);
        self::assertSame([$discount->code], array_values(array_unique(array_map(static fn (OrderLine $line): ?string => $line->getSourceOption(), $discountLines))));

        foreach (['standard|210000|NL|origin', 'reduced|90000|NL|origin', null] as $rate) {
            $atRate = array_filter($lines, static fn (OrderLine $line): bool => $line->getTaxDecision()?->key() === $rate);
            $discountAtRate = -array_sum(array_map(static fn (OrderLine $line): int => $line->getKind() === OrderLineKind::Discount ? $line->getGrossMinor() : 0, $atRate));
            $sharesAtRate = array_sum(array_map(static fn (OrderLine $line): int => $line->getDiscountShareMinor(), $atRate));
            self::assertSame($discountAtRate, $sharesAtRate);
        }
    }

    public function testValuesTheFormDoesNotOfferAddNothing(): void
    {
        $lines = $this->roundTrip($this->receipt([
            'tickets' => '101',
            'meals' => ['lobster', 'veg'],
            'shirt' => '1',
            'price' => '0.01',
        ]));

        self::assertSame([
            ['meals-field', 'veg', 1210],
            ['shirt-field', null, 1363],
        ], array_map(static fn (OrderLine $line): array => [$line->getSourceField(), $line->getSourceOption(), $line->getGrossMinor()], $lines));
    }

    /**
     * Builds the order from the receipt, rebuilds the receipt from the order and checks both are the same.
     *
     * @return list<OrderLine>
     */
    private function roundTrip(ReceiptInterface $receipt): array
    {
        $lines = OrderLineFactory::fromReceipt($receipt);
        self::assertNotSame([], $lines);
        $order = new Order(new Submission(new \Yiggle\Hive\Form\Domain\Model\Form()), $receipt->getCurrency(), $lines, new \DateTimeImmutable());
        $rebuilt = OrderReceipt::of($order);

        self::assertSame($receipt->getTotalMinor(), $order->getTotal()->minor);
        self::assertSame($receipt->getTotalMinor(), $rebuilt->getTotalMinor());
        self::assertSame(self::normalized($receipt), self::normalized($rebuilt));
        self::assertEquals($receipt->getVatBreakdown(), $rebuilt->getVatBreakdown());
        self::assertEquals($receipt->getGroupedLines(), $rebuilt->getGroupedLines());

        return $order->getLines();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function normalized(ReceiptInterface $receipt): array
    {
        return array_map(static fn (ReceiptLine $line): array => [
            'label' => $line->label,
            'amount' => $line->amountMinor,
            'description' => $line->description,
            'group' => [$line->groupKey, $line->groupTitle, $line->itemTitle],
            'vat' => array_map(static fn (VatPart $part): array => [$part->tax->key(), $part->grossMinor, $part->vatMinor], $line->vatParts),
            'unit' => [$line->quantity, $line->unitPriceMinor(), $line->unitIncludesVat],
            'source' => [$line->sourceField, $line->sourceKey, $line->sourceOption, $line->discountCode],
        ], array_values($receipt->getLines()));
    }

    /**
     * Tickets € 15,00 each without VAT, meals including 21% VAT (veg € 12,10, fish € 10,00), a shirt € 12,50
     * excluding 9% VAT and a repeatable group with a € 7,50 lunch per person.
     *
     * @param array<string, mixed> $answers
     */
    private function receipt(array $answers, ?AppliedDiscount $discount = null): ReceiptInterface
    {
        $form = new Form('form');
        $this->paymentSettings->save($form, new PaymentSettings(discountCodesEnabled: true));
        $step = new Step('step');
        $form->addStep($step);
        foreach ([
            'tickets' => [CoreFieldType::QUANTITY_WITH_PRICE, [
                'price' => '15.00',
            ]],
            'meals' => [CoreFieldType::CHOICE_WITH_PRICE, [
                'multiple' => true,
                'taxCategory' => 'standard',
                'options' => [[
                    'value' => 'veg',
                    'label' => 'Vegetarian',
                    'price' => '12.10',
                ], [
                    'value' => 'fish',
                    'label' => 'Fish',
                    'price' => '10.00',
                ], [
                    'value' => 'plain',
                    'label' => 'meals',
                    'price' => '5.00',
                ]],
            ]],
            'shirt' => [CoreFieldType::CHECKBOX_WITH_PRICE, [
                'price' => '12.50',
                'taxCategory' => 'reduced',
                'pricesExcludeTax' => true,
            ]],
            'people' => [CoreFieldType::REPEATABLE_GROUP, [
                'rowFields' => [[
                    'type' => CoreFieldType::CHECKBOX_WITH_PRICE,
                    'name' => 'lunch',
                    'label' => 'Lunch',
                    'price' => '7.50',
                ]],
            ]],
        ] as $name => [$type, $config]) {
            $field = new Field($name . '-field');
            $field->rename($name);
            $field->relabel(ucfirst($name));
            $field->changeType($type);
            $field->configure($config);
            $step->addStepField(new StepField($step, $field));
        }

        $data = $answers;
        if ($discount !== null) {
            $data[DiscountResolver::SNAPSHOT] = $discount->toArray();
        }

        return $this->calculator()->getReceipt($form, [
            'step' => $data,
        ]);
    }

    private function calculator(): PriceCalculator
    {
        return new PriceCalculator(
            FieldPrices::registry(),
            new ConditionEvaluator(),
            new DiscountResolver(paymentSettings: $this->paymentSettings),
            paymentSettings: $this->paymentSettings,
            taxes: EuVatTaxes::quoter(),
        );
    }
}
