<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Commerce\Application\Order;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\Hive\Commerce\Application\Discount\DiscountResolver;
use Yiggle\Hive\Commerce\Application\Order\OrderLineFactory;
use Yiggle\Hive\Commerce\Application\Order\OrderReceipt;
use Yiggle\Hive\Commerce\Application\Pricing\PriceCalculator;
use Yiggle\Hive\Commerce\Domain\Model\AppliedDiscount;
use Yiggle\Hive\Commerce\Domain\Model\DiscountType;
use Yiggle\Hive\Commerce\Domain\Model\Order;
use Yiggle\Hive\Commerce\Domain\Model\OrderLine;
use Yiggle\Hive\Commerce\Domain\Model\OrderLineKind;
use Yiggle\Hive\Commerce\Domain\Model\PaymentSettings;
use Yiggle\Hive\Form\Application\Condition\ConditionEvaluator;
use Yiggle\Hive\Form\Application\FieldType\WizardFieldTypeRegistry;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\Model\WizardField;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Form\Domain\Model\WizardStep;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Form\Domain\Receipt\WizardReceiptInterface;
use Yiggle\Hive\Form\Domain\Vat\VatPart;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmission;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\CheckboxWithPriceFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\ChoiceWithPriceFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\QuantityWithPriceFieldTypeHandler;
use Yiggle\Hive\Tests\Support\Commerce\InMemoryFormPaymentSettings;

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
            $line->getUnitPriceCents(),
            $line->getGrossCents(),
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
        self::assertSame(750, $lines[1]->getGrossCents());
    }

    public function testRoundingIsTheReceiptsPerLineRounding(): void
    {
        $lines = $this->roundTrip($this->receipt([
            'meals' => ['veg', 'fish'],
            'shirt' => '1',
        ]));

        $standard = new TaxDecision(TaxCategory::Standard, 210000, TaxJurisdiction::country('NL'), TaxScheme::Origin, SupplyKind::Admission);
        $reduced = new TaxDecision(TaxCategory::Reduced, 90000, TaxJurisdiction::country('NL'), TaxScheme::Origin, SupplyKind::Admission);
        foreach ([[$standard, 1210, true], [$standard, 1000, true], [$reduced, 1250, false]] as $index => [$rate, $price, $includesVat]) {
            $expected = VatPart::forLine($rate, $price, $includesVat);
            self::assertSame([$expected->grossCents, $expected->vatCents, $expected->netCents()], [$lines[$index]->getGrossCents(), $lines[$index]->getTaxCents(), $lines[$index]->getNetCents()]);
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
        $discountCents = -array_sum(array_map(static fn (OrderLine $line): int => $line->getGrossCents(), $discountLines));
        $shares = array_sum(array_map(static fn (OrderLine $line): int => $line->getDiscountShareCents(), $lines));
        self::assertSame($discountCents, $shares);
        self::assertSame([$discount->code], array_values(array_unique(array_map(static fn (OrderLine $line): ?string => $line->getSourceOption(), $discountLines))));

        foreach (['standard|210000|NL|origin', 'reduced|90000|NL|origin', null] as $rate) {
            $atRate = array_filter($lines, static fn (OrderLine $line): bool => $line->getTaxDecision()?->key() === $rate);
            $discountAtRate = -array_sum(array_map(static fn (OrderLine $line): int => $line->getKind() === OrderLineKind::Discount ? $line->getGrossCents() : 0, $atRate));
            $sharesAtRate = array_sum(array_map(static fn (OrderLine $line): int => $line->getDiscountShareCents(), $atRate));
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
        ], array_map(static fn (OrderLine $line): array => [$line->getSourceField(), $line->getSourceOption(), $line->getGrossCents()], $lines));
    }

    /**
     * Builds the order from the receipt, rebuilds the receipt from the order and checks both are the same.
     *
     * @return list<OrderLine>
     */
    private function roundTrip(WizardReceiptInterface $receipt): array
    {
        $lines = OrderLineFactory::fromReceipt($receipt);
        self::assertNotSame([], $lines);
        $order = new Order(new WizardSubmission(), $receipt->getCurrency(), $lines, new \DateTimeImmutable());
        $rebuilt = OrderReceipt::of($order);

        self::assertSame($receipt->getTotalCents(), $order->getTotal()->cents);
        self::assertSame($receipt->getTotalCents(), $rebuilt->getTotalCents());
        self::assertSame(self::normalized($receipt), self::normalized($rebuilt));
        self::assertEquals($receipt->getVatBreakdown(), $rebuilt->getVatBreakdown());
        self::assertEquals($receipt->getGroupedLines(), $rebuilt->getGroupedLines());

        return $order->getLines();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function normalized(WizardReceiptInterface $receipt): array
    {
        return array_map(static fn (ReceiptLine $line): array => [
            'label' => $line->label,
            'amount' => $line->amountCents,
            'description' => $line->description,
            'group' => [$line->groupKey, $line->groupTitle, $line->itemTitle],
            'vat' => array_map(static fn (VatPart $part): array => [$part->tax->key(), $part->grossCents, $part->vatCents], $line->vatParts),
            'unit' => [$line->quantity, $line->unitPriceCents(), $line->unitIncludesVat],
            'source' => [$line->sourceField, $line->sourceKey, $line->sourceOption, $line->discountCode],
        ], array_values($receipt->getLines()));
    }

    /**
     * Tickets € 15,00 each without VAT, meals including 21% VAT (veg € 12,10, fish € 10,00), a shirt € 12,50
     * excluding 9% VAT and a repeatable group with a € 7,50 lunch per person.
     *
     * @param array<string, mixed> $answers
     */
    private function receipt(array $answers, ?AppliedDiscount $discount = null): WizardReceiptInterface
    {
        $form = new WizardForm('form');
        $this->paymentSettings->save($form, new PaymentSettings(discountCodesEnabled: true));
        $step = new WizardStep('step');
        $form->addStep($step);
        foreach ([
            'tickets' => [CoreFieldType::QUANTITY_WITH_PRICE, [
                'price' => '15.00',
            ]],
            'meals' => [CoreFieldType::CHOICE_WITH_PRICE, [
                'multiple' => true,
                'vatRate' => 'standard',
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
                'vatRate' => 'reduced',
                'pricesExcludeVat' => true,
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
            $field = new WizardField($name . '-field');
            $field->setName($name);
            $field->setLabel(ucfirst($name));
            $field->setType($type);
            $field->setConfig($config);
            $step->addStepField(new WizardStepField($step, $field));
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
        $translator = new IdentityTranslator();
        $handlers = [
            CoreFieldType::QUANTITY_WITH_PRICE => static fn (): QuantityWithPriceFieldTypeHandler => new QuantityWithPriceFieldTypeHandler($translator),
            CoreFieldType::CHOICE_WITH_PRICE => static fn (): ChoiceWithPriceFieldTypeHandler => new ChoiceWithPriceFieldTypeHandler($translator),
            CoreFieldType::CHECKBOX_WITH_PRICE => static fn (): CheckboxWithPriceFieldTypeHandler => new CheckboxWithPriceFieldTypeHandler($translator),
        ];

        return new PriceCalculator(
            new WizardFieldTypeRegistry(new ServiceLocator($handlers)),
            new ConditionEvaluator(),
            new DiscountResolver(paymentSettings: $this->paymentSettings),
            paymentSettings: $this->paymentSettings,
        );
    }
}
