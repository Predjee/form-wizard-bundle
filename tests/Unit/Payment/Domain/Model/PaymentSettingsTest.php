<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Payment\Domain\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;

final class PaymentSettingsTest extends TestCase
{
    public function testDefaultsToNoPaymentInEuro(): void
    {
        $settings = new PaymentSettings();

        self::assertSame(PaymentMode::Offline, $settings->getPaymentMode());
        self::assertNull($settings->getPaymentProvider());
        self::assertSame('EUR', $settings->getCurrency());
        self::assertNull($settings->getFixedAmount());
        self::assertFalse($settings->isDiscountCodesEnabled());
        self::assertFalse($settings->getShowReceipt());
    }

    public function testAFormThatNeverChosePaysOfflineWithoutAProvider(): void
    {
        $settings = PaymentSettings::defaultFor([]);

        self::assertSame(PaymentMode::Offline, $settings->getPaymentMode());
        self::assertNull($settings->getPaymentProvider());
    }

    public function testAFormThatNeverChosePaysOnlineThroughTheOnlyProvider(): void
    {
        $settings = PaymentSettings::defaultFor(['mollie']);

        self::assertSame(PaymentMode::Online, $settings->getPaymentMode());
        self::assertSame('mollie', $settings->getPaymentProvider());
    }

    public function testAFormThatNeverChosePaysOfflineWhenTheEditorMustPickOneOfSeveralProviders(): void
    {
        $settings = PaymentSettings::defaultFor(['mollie', 'stripe']);

        self::assertSame(PaymentMode::Offline, $settings->getPaymentMode());
        self::assertNull($settings->getPaymentProvider());
    }

    public function testWithersReturnANewInstanceAndLeaveTheOriginalUntouched(): void
    {
        $original = new PaymentSettings();

        $changed = $original
            ->withPaymentMode(PaymentMode::Online)
            ->withPaymentProvider('mollie')
            ->withCurrency('USD')
            ->withFixedAmount('12')
            ->withDiscountCodesEnabled(true)
            ->withShowReceipt(true);

        self::assertNotSame($original, $changed);
        self::assertEquals(new PaymentSettings(), $original);
        self::assertSame(PaymentMode::Online, $changed->getPaymentMode());
        self::assertSame('mollie', $changed->getPaymentProvider());
        self::assertSame('USD', $changed->getCurrency());
        self::assertSame('12.00', $changed->getFixedAmount());
        self::assertTrue($changed->isDiscountCodesEnabled());
        self::assertTrue($changed->getShowReceipt());
    }

    public function testFixedAmountAcceptsACommaAndIsClearedByAnEmptyString(): void
    {
        $settings = new PaymentSettings(fixedAmount: '10,5');
        self::assertSame('10.50', $settings->getFixedAmount());

        self::assertNull($settings->withFixedAmount('')->getFixedAmount());
        self::assertNull($settings->withFixedAmount(null)->getFixedAmount());
    }

    public function testRejectsANonNumericFixedAmount(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PaymentSettings()->withFixedAmount('abc');
    }

    #[DataProvider('invalidCurrencies')]
    public function testRejectsAnInvalidCurrencyCode(string $currency): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PaymentSettings(currency: $currency);
    }

    #[DataProvider('invalidCurrencies')]
    public function testWithCurrencyRejectsAnInvalidCurrencyCode(string $currency): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PaymentSettings()->withCurrency($currency);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidCurrencies(): iterable
    {
        yield 'empty' => [''];
        yield 'lower case' => ['eur'];
        yield 'too long' => ['EURO'];
        yield 'symbol' => ['€'];
    }
}
