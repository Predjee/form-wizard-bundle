<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Domain\Shop;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Domain\Shop\InvoiceNumberFormat;

/**
 * Same cases as `tests/js/invoice_number.test.mjs`, so the admin preview shows what the server stores.
 */
final class InvoiceNumberFormatTest extends TestCase
{
    public function testTheNumberIsThePrefixTheYearAndThePaddedRunningNumber(): void
    {
        $date = new \DateTimeImmutable('2027-03-01');

        self::assertSame('2027-00001', new InvoiceNumberFormat()->format(1, $date));
        self::assertSame('INV-0042', new InvoiceNumberFormat('INV-', false, 4)->format(42, $date));
        self::assertSame('F/2026-007', new InvoiceNumberFormat('F/', true, 3)->format(7, new \DateTimeImmutable('2026-12-31')));
    }

    public function testARunningNumberWiderThanTheDigitsIsNotCut(): void
    {
        self::assertSame('1000', new InvoiceNumberFormat('', false, 3)->format(1000, new \DateTimeImmutable()));
    }

    #[DataProvider('invalidFormats')]
    public function testAnInvalidFormatIsRefused(string $prefix, int $digits): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new InvoiceNumberFormat($prefix, true, $digits);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function invalidFormats(): iterable
    {
        yield 'a space in the prefix' => ['a b', 5];
        yield 'markup in the prefix' => ['<b>', 5];
        yield 'a prefix of 13 characters' => ['THIRTEEN-CHAR', 5];
        yield 'two digits' => ['', 2];
        yield 'nine digits' => ['', 9];
    }
}
