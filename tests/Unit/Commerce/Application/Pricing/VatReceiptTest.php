<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Application\Pricing;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Form\Domain\Vat\VatRate;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryFormPaymentSettings;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\VatFormFixture;

final class VatReceiptTest extends TestCase
{
    use VatFormFixture;

    public function testPricesExcludingVatGetVatAddedAndOthersKeepTheirAmount(): void
    {
        $lines = $this->calculator()->getReceipt($this->form(), $this->data())->getLines();

        self::assertCount(3, $lines);
        self::assertSame(1210, $lines[0]->amountCents);
        self::assertSame(545, $lines[1]->amountCents);
        self::assertSame(300, $lines[2]->amountCents);
        self::assertSame([], $lines[2]->vatParts);
    }

    public function testReceiptShowsSubtotalVatPerRateAndTotal(): void
    {
        $receipt = $this->calculator()->getReceipt($this->form(), $this->data());

        self::assertTrue($receipt->hasVat());
        self::assertSame(2055, $receipt->getTotalCents());
        self::assertSame(255, $receipt->getVatCents());
        self::assertSame(1800, $receipt->getSubtotalCents());

        $breakdown = [];
        foreach ($receipt->getVatBreakdown() as $rate) {
            $breakdown[$rate['rate']->value] = [$rate['net'], $rate['vat'], $rate['gross']];
        }
        self::assertSame([
            VatRate::Standard->value => [1000, 210, 1210],
            VatRate::Reduced->value => [500, 45, 545],
        ], $breakdown);
    }

    public function testFormWithoutRatesHasNoVat(): void
    {
        $form = $this->form();
        $step = $form->getSteps()[0];
        self::assertNotNull($step);
        foreach ($step->getStepFields() as $stepField) {
            $stepField->getField()->setConfig([]);
        }

        $receipt = $this->calculator()->getReceipt($form, $this->data());

        self::assertFalse($receipt->hasVat());
        self::assertSame([], $receipt->getVatBreakdown());
        self::assertSame(1845, $receipt->getTotalCents());
        self::assertSame(1845, $receipt->getSubtotalCents());
    }

    public function testCurrencyComesFromTheFormAndDefaultsToEuro(): void
    {
        $form = $this->form();
        self::assertSame('EUR', $this->calculator()->getReceipt($form, $this->data())->getCurrency());

        $paymentSettings = InMemoryFormPaymentSettings::with($form, new PaymentSettings(currency: 'USD'));

        self::assertSame('USD', $this->calculator($paymentSettings)->getReceipt($form, $this->data())->getCurrency());
    }
}
