<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Application\Pricing;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Yiggle\FormWizardBundle\Commerce\Application\Discount\DiscountResolver;
use Yiggle\FormWizardBundle\Commerce\Application\Pricing\PriceCalculator;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\AppliedDiscount;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountType;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionEvaluator;
use Yiggle\FormWizardBundle\Form\Application\FieldType\WizardFieldTypeRegistry;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Form\Domain\Vat\VatRate;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryFormPaymentSettings;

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
        self::assertSame(-1150, $discount->amountCents);
        self::assertSame(1150, $receipt->getTotalCents());

        $breakdown = [];
        foreach ($receipt->getVatBreakdown() as $rate) {
            $breakdown[$rate['rate']->value] = [$rate['gross'], $rate['vat']];
        }
        self::assertSame([
            VatRate::Standard->value => [605, 105],
            VatRate::Reduced->value => [545, 45],
        ], $breakdown);
    }

    public function testTotalNeverGoesBelowZero(): void
    {
        $receipt = $this->calculator()->getReceipt($this->form(), $this->data(new AppliedDiscount('ALL', DiscountType::Fixed, 99_999)));

        self::assertSame(-2300, $receipt->getLines()[2]->amountCents);
        self::assertSame(0, $receipt->getTotalCents());
    }

    public function testNoDiscountLineWhenTheFormHasDiscountCodesOff(): void
    {
        $form = $this->form();
        $this->paymentSettings->save($form, new PaymentSettings(discountCodesEnabled: false));

        $receipt = $this->calculator()->getReceipt($form, $this->data(new AppliedDiscount('HALF', DiscountType::Percentage, 50)));

        self::assertCount(2, $receipt->getLines());
        self::assertSame(2300, $receipt->getTotalCents());
    }

    private function calculator(): PriceCalculator
    {
        return new PriceCalculator(new WizardFieldTypeRegistry(new ServiceLocator([])), new ConditionEvaluator(), new DiscountResolver(paymentSettings: $this->paymentSettings));
    }

    // € 12,10 at 21% and € 10,90 at 9% VAT, both prices including VAT.
    private function form(): WizardForm
    {
        $form = new WizardForm('form');
        $this->paymentSettings->save($form, new PaymentSettings(discountCodesEnabled: true));
        $step = new WizardStep('step');
        $form->addStep($step);
        foreach ([
            'standard' => ['12.10', '21'],
            'reduced' => ['10.90', '9'],
        ] as $name => [$price, $rate]) {
            $field = new WizardField($name);
            $field->setName($name);
            $field->setType('text');
            $field->setConfig([
                'vatRate' => $rate,
            ]);
            $stepField = new WizardStepField($step, $field);
            $stepField->setBasePrice($price);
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
