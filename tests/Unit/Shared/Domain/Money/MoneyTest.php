<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Shared\Domain\Money;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Shared\Domain\Money\Money;

final class MoneyTest extends TestCase
{
    public function testAddsAndNegatesInOneCurrency(): void
    {
        $sum = new Money(1250, 'eur')->add(new Money(-250, 'EUR'));

        self::assertTrue($sum->equals(new Money(1000, 'EUR')));
        self::assertTrue($sum->negate()->equals(new Money(-1000, 'EUR')));
        self::assertTrue(Money::zero('USD')->equals(new Money(0, 'USD')));
    }

    public function testNeverAddsDifferentCurrencies(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Money(100, 'EUR')->add(new Money(100, 'USD'));
    }

    public function testRejectsWhatIsNotACurrencyCode(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Money(100, 'EURO');
    }
}
