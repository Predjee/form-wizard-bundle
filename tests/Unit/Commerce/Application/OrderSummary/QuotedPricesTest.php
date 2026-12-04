<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Application\OrderSummary;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Application\OrderSummary\QuotedPrices;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\ReceiptLine;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceipt;

final class QuotedPricesTest extends TestCase
{
    public function testAnotherUnitPriceForTheSameChoiceIsAChange(): void
    {
        $earlier = QuotedPrices::of(self::receipt(self::meal('fish', 1, 1800)));
        $now = QuotedPrices::of(self::receipt(self::meal('fish', 1, 2000)));

        self::assertTrue($now->changedSince($earlier));
    }

    public function testMoreOfTheSameAtTheSamePriceIsNoChange(): void
    {
        $earlier = QuotedPrices::of(self::receipt(self::meal('fish', 1, 1800)));
        $now = QuotedPrices::of(self::receipt(self::meal('fish', 3, 1800)));

        self::assertFalse($now->changedSince($earlier));
    }

    public function testChoosingAnotherOptionIsNoChange(): void
    {
        $earlier = QuotedPrices::of(self::receipt(self::meal('fish', 1, 1800)));
        $now = QuotedPrices::of(self::receipt(self::meal('meat', 1, 2400)));

        self::assertFalse($now->changedSince($earlier));
    }

    public function testDiscountsAndLinesWithoutASourceAreNotQuoted(): void
    {
        $quote = QuotedPrices::of(self::receipt(
            new ReceiptLine('Registration', 1000),
            new ReceiptLine('Discount (SPRING)', -500, sourceField: 'code', discountCode: 'SPRING'),
        ));

        self::assertSame([], $quote->unitCents);
    }

    private static function meal(string $option, int $quantity, int $unitCents): ReceiptLine
    {
        return new ReceiptLine('Meal', $quantity * $unitCents, quantity: $quantity, unitCents: $unitCents, sourceField: 'meal', sourceOption: $option);
    }

    private static function receipt(ReceiptLine ...$lines): WizardReceipt
    {
        return new WizardReceipt(array_values($lines), array_sum(array_map(static fn (ReceiptLine $line): int => $line->amountCents, $lines)));
    }
}
