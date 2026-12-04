<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Domain\Vat;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxDecision;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxScheme;
use Yiggle\FormWizardBundle\Form\Domain\Vat\VatPart;

final class VatPartTest extends TestCase
{
    /**
     * @return iterable<string, array{TaxDecision, int, bool, int, int, int}>
     */
    public static function lines(): iterable
    {
        // rate, price, includes VAT, expected gross, VAT, net
        yield '21% included' => [self::nl(TaxCategory::Standard, 2100), 1210, true, 1210, 210, 1000];
        yield '21% excluded' => [self::nl(TaxCategory::Standard, 2100), 1000, false, 1210, 210, 1000];
        yield '9% included' => [self::nl(TaxCategory::Reduced, 900), 545, true, 545, 45, 500];
        yield '21% included, rounded' => [self::nl(TaxCategory::Standard, 2100), 100, true, 100, 17, 83];
        yield '9% excluded, rounded' => [self::nl(TaxCategory::Reduced, 900), 50, false, 55, 5, 50];
        yield '21% excluded, half rounds up' => [self::nl(TaxCategory::Standard, 2100), 50, false, 61, 11, 50];
        yield '0% included' => [self::nl(TaxCategory::Zero, 0), 1000, true, 1000, 0, 1000];
        yield 'exempt excluded' => [new TaxDecision(TaxCategory::Exempt, 0, 'NL', TaxScheme::Exempt), 1000, false, 1000, 0, 1000];
    }

    #[DataProvider('lines')]
    public function testOneRoundingRulePerLine(TaxDecision $rate, int $price, bool $includesVat, int $gross, int $vat, int $net): void
    {
        $part = VatPart::forLine($rate, $price, $includesVat);

        self::assertSame($rate, $part->tax);
        self::assertSame($gross, $part->grossCents);
        self::assertSame($vat, $part->vatCents);
        self::assertSame($net, $part->netCents());
    }

    public function testBasisPointsRoundTheSameAsWholePercentages(): void
    {
        for ($price = 1; $price <= 5000; ++$price) {
            foreach ([[2100, 21], [900, 9]] as [$basisPoints, $percentage]) {
                $net = intdiv($price * 100 + intdiv(100 + $percentage, 2), 100 + $percentage);
                self::assertSame($price - $net, VatPart::forLine(self::nl(TaxCategory::Standard, $basisPoints), $price, true)->vatCents);
                self::assertSame(intdiv($price * $percentage + 50, 100), VatPart::forLine(self::nl(TaxCategory::Standard, $basisPoints), $price, false)->vatCents);
            }
        }
    }

    public function testAFractionalRate(): void
    {
        $part = VatPart::forLine(self::nl(TaxCategory::Reduced, 550), 1055, true);

        self::assertSame([1055, 55, 1000], [$part->grossCents, $part->vatCents, $part->netCents()]);
        self::assertSame('5.5', $part->tax->getPercentage());
    }

    private static function nl(TaxCategory $category, int $basisPoints): TaxDecision
    {
        return new TaxDecision($category, $basisPoints, 'NL', TaxScheme::Domestic);
    }
}
