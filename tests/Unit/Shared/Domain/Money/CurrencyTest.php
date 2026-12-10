<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Shared\Domain\Money;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Intl\Currencies;
use Yiggle\Hive\Shared\Domain\Money\Currency;

final class CurrencyTest extends TestCase
{
    public function testEveryCurrencyHasTheMinorUnitIntlKnows(): void
    {
        foreach (Currencies::getCurrencyCodes() as $code) {
            self::assertSame(Currencies::getFractionDigits($code), Currency::of($code)->fractionDigits, $code);
        }
    }

    /**
     * @return iterable<string, array{string, mixed, int}>
     */
    public static function amounts(): iterable
    {
        yield 'euro' => ['EUR', '12.50', 1250];
        yield 'euro with a comma' => ['EUR', '12,5', 1250];
        yield 'euro with a sign' => ['EUR', '€ 7', 700];
        yield 'euro rounded half up' => ['EUR', '0.005', 1];
        yield 'euro integer' => ['EUR', 15, 1500];
        yield 'euro float' => ['EUR', 19.99, 1999];
        yield 'yen' => ['JPY', '1000', 1000];
        yield 'yen with decimals rounded' => ['JPY', '1000.5', 1001];
        yield 'dinar' => ['KWD', '1.250', 1250];
        yield 'dinar short' => ['KWD', '2.5', 2500];
        yield 'negative' => ['EUR', '-3.10', -310];
        yield 'nothing' => ['EUR', '', 0];
        yield 'no number' => ['EUR', 'abc', 0];
        yield 'null' => ['EUR', null, 0];
    }

    #[DataProvider('amounts')]
    public function testAnAmountBecomesMinorUnits(string $code, mixed $decimal, int $minor): void
    {
        self::assertSame($minor, Currency::of($code)->toMinor($decimal));
    }

    public function testMinorUnitsBecomeADecimal(): void
    {
        self::assertSame('12.50', Currency::of('EUR')->toDecimal(1250));
        self::assertSame('0.05', Currency::of('EUR')->toDecimal(5));
        self::assertSame('-3.10', Currency::of('EUR')->toDecimal(-310));
        self::assertSame('1000', Currency::of('JPY')->toDecimal(1000));
        self::assertSame('1.250', Currency::of('KWD')->toDecimal(1250));
        self::assertSame('0.005', Currency::of('KWD')->toDecimal(5));
    }

    public function testACodeIsThreeLetters(): void
    {
        self::assertSame('USD', Currency::of(' usd ')->code);
        $this->expectException(\InvalidArgumentException::class);
        Currency::of('EURO');
    }
}
