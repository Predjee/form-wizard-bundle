<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Pricing\Application;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Tax\VatFormFixture;

final class VatReceiptTest extends TestCase
{
    use VatFormFixture;

    public function testPricesExcludingVatGetVatAddedAndOthersKeepTheirAmount(): void
    {
        $lines = $this->calculator()->getReceipt($this->form(), $this->data())->getLines();

        self::assertCount(3, $lines);
        self::assertSame(1210, $lines[0]->amountMinor);
        self::assertSame(545, $lines[1]->amountMinor);
        self::assertSame(300, $lines[2]->amountMinor);
        self::assertSame([], $lines[2]->vatParts);
    }

    public function testReceiptShowsSubtotalVatPerRateAndTotal(): void
    {
        $receipt = $this->calculator()->getReceipt($this->form(), $this->data());

        self::assertTrue($receipt->hasVat());
        self::assertSame(2055, $receipt->getTotalMinor());
        self::assertSame(255, $receipt->getVatMinor());
        self::assertSame(1800, $receipt->getSubtotalMinor());

        $breakdown = [];
        foreach ($receipt->getVatBreakdown() as $rate) {
            $breakdown[$rate['rate']->key()] = [$rate['net'], $rate['vat'], $rate['gross']];
        }
        self::assertSame([
            'standard|210000|NL|origin|vat' => [1000, 210, 1210],
            'reduced|90000|NL|origin|vat' => [500, 45, 545],
        ], $breakdown);
    }

    public function testFormWithoutRatesHasNoVat(): void
    {
        $form = $this->form();
        $step = $form->getSteps()[0];
        self::assertNotNull($step);
        foreach ($step->getStepFields() as $stepField) {
            $stepField->getField()->configure([]);
        }

        $receipt = $this->calculator()->getReceipt($form, $this->data());

        self::assertFalse($receipt->hasVat());
        self::assertSame([], $receipt->getVatBreakdown());
        self::assertSame(1845, $receipt->getTotalMinor());
        self::assertSame(1845, $receipt->getSubtotalMinor());
    }

    public function testCurrencyComesFromTheFormAndDefaultsToEuro(): void
    {
        $form = $this->form();
        self::assertSame('EUR', $this->calculator()->getReceipt($form, $this->data())->getCurrency());

        $paymentSettings = InMemoryFormPaymentSettings::with($form, new PaymentSettings(currency: 'USD'));

        self::assertSame('USD', $this->calculator($paymentSettings)->getReceipt($form, $this->data())->getCurrency());
    }
}
