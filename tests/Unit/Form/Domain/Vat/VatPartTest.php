<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Domain\Vat;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Domain\Vat\VatPart;
use Yiggle\FormWizardBundle\Form\Domain\Vat\VatRate;

final class VatPartTest extends TestCase
{
    /**
     * @return iterable<string, array{VatRate, int, bool, int, int, int}>
     */
    public static function lines(): iterable
    {
        // rate, price, includes VAT, expected gross, VAT, net
        yield '21% included' => [VatRate::Standard, 1210, true, 1210, 210, 1000];
        yield '21% excluded' => [VatRate::Standard, 1000, false, 1210, 210, 1000];
        yield '9% included' => [VatRate::Reduced, 545, true, 545, 45, 500];
        yield '21% included, rounded' => [VatRate::Standard, 100, true, 100, 17, 83];
        yield '9% excluded, rounded' => [VatRate::Reduced, 50, false, 55, 5, 50];
        yield '21% excluded, half rounds up' => [VatRate::Standard, 50, false, 61, 11, 50];
        yield '0% included' => [VatRate::Zero, 1000, true, 1000, 0, 1000];
        yield 'exempt excluded' => [VatRate::Exempt, 1000, false, 1000, 0, 1000];
    }

    #[DataProvider('lines')]
    public function testOneRoundingRulePerLine(VatRate $rate, int $price, bool $includesVat, int $gross, int $vat, int $net): void
    {
        $part = VatPart::forLine($rate, $price, $includesVat);

        self::assertSame($rate, $part->rate);
        self::assertSame($gross, $part->grossCents);
        self::assertSame($vat, $part->vatCents);
        self::assertSame($net, $part->netCents());
    }

    public function testExemptCountsAsZeroPercent(): void
    {
        self::assertSame(0, VatRate::Exempt->percentage());
        self::assertSame(21, VatRate::Standard->percentage());
    }
}
