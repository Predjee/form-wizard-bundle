<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Pricing\Application;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Yiggle\Hive\Discount\Application\DiscountResolver;
use Yiggle\Hive\Discount\Domain\Model\AppliedDiscount;
use Yiggle\Hive\Discount\Domain\Model\DiscountType;
use Yiggle\Hive\Form\Application\Condition\ConditionEvaluator;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Pricing\Application\FieldType\FieldPriceRegistry;
use Yiggle\Hive\Pricing\Application\PriceCalculator;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Tax\EuVatTaxes;

final class DiscountReceiptTest extends TestCase
{
    private InMemoryFormPaymentSettings $paymentSettings;

    #[\Override]
    protected function setUp(): void
    {
        $this->paymentSettings = new InMemoryFormPaymentSettings();
    }

    public function testDiscountIsItsOwnLineAndSplitsVatPerRate(): void
    {
        $receipt = $this->calculator()->getReceipt($this->form(), $this->data(new AppliedDiscount('HALF', DiscountType::Percentage, 50)));

        $lines = $receipt->getLines();
        self::assertCount(3, $lines);
        $discount = $lines[2];
        self::assertSame('Discount HALF', $discount->label);
        self::assertSame(-1150, $discount->amountMinor);
        self::assertSame(1150, $receipt->getTotalMinor());

        $breakdown = [];
        foreach ($receipt->getVatBreakdown() as $rate) {
            $breakdown[$rate['rate']->key()] = [$rate['gross'], $rate['vat']];
        }
        self::assertSame([
            'standard|210000|NL|origin|vat' => [605, 105],
            'reduced|90000|NL|origin|vat' => [545, 45],
        ], $breakdown);
    }

    public function testTotalNeverGoesBelowZero(): void
    {
        $receipt = $this->calculator()->getReceipt($this->form(), $this->data(new AppliedDiscount('ALL', DiscountType::Fixed, 99_999)));

        self::assertSame(-2300, $receipt->getLines()[2]->amountMinor);
        self::assertSame(0, $receipt->getTotalMinor());
    }

    public function testNoDiscountLineWhenTheFormHasDiscountCodesOff(): void
    {
        $form = $this->form();
        $this->paymentSettings->save($form, new PaymentSettings(discountCodesEnabled: false));

        $receipt = $this->calculator()->getReceipt($form, $this->data(new AppliedDiscount('HALF', DiscountType::Percentage, 50)));

        self::assertCount(2, $receipt->getLines());
        self::assertSame(2300, $receipt->getTotalMinor());
    }

    private function calculator(): PriceCalculator
    {
        return new PriceCalculator(new FieldPriceRegistry(new ServiceLocator([])), new ConditionEvaluator(), new DiscountResolver(paymentSettings: $this->paymentSettings), taxes: EuVatTaxes::quoter());
    }

    // € 12,10 at 21% and € 10,90 at 9% VAT, both prices including VAT.
    private function form(): Form
    {
        $form = new Form('form');
        $this->paymentSettings->save($form, new PaymentSettings(discountCodesEnabled: true));
        $step = new Step('step');
        $form->addStep($step);
        foreach ([
            'standard' => ['12.10', 'standard'],
            'reduced' => ['10.90', 'reduced'],
        ] as $name => [$price, $rate]) {
            $field = new Field($name);
            $field->rename($name);
            $field->changeType('text');
            $field->configure([
                'taxCategory' => $rate,
            ]);
            $stepField = new StepField($step, $field);
            $stepField->chargeBasePrice($price);
            $step->addStepField($stepField);
        }

        return $form;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function data(AppliedDiscount $discount): array
    {
        return [
            'step' => [
                'standard' => '',
                'reduced' => '',
                DiscountResolver::SNAPSHOT => $discount->toArray(),
            ],
        ];
    }
}
