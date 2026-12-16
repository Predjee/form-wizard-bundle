<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Pricing;

use Symfony\Component\DomCrawler\Crawler;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Twig\Environment;
use Yiggle\Hive\Form\Domain\Receipt\BuyerKind;
use Yiggle\Hive\Form\Domain\Receipt\Receipt;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Form\Domain\Vat\VatPart;
use Yiggle\Hive\Pricing\Application\OrderSummary\OrderSummaryNotice;
use Yiggle\Hive\Pricing\Application\OrderSummary\OrderSummaryNoticeKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

/**
 * The order summary is rendered on the server, so what these tests see is what a visitor without JavaScript sees.
 */
final class OrderSummaryFunctionalTest extends FunctionalTestCase
{
    public function testAConsumerSeesTheTotalAndTheVatItIncludesInTheFormLocale(): void
    {
        $summary = $this->render(self::receipt(self::line('Ticket', 12100, new TaxDecision(TaxCategory::Standard, 210000, TaxJurisdiction::country('NL'), TaxScheme::Origin, taxName: 'vat'))), 'nl');

        self::assertSame(['Ticket', 'Totaal'], self::labels($summary));
        self::assertCount(0, $summary->filter('.hive-receipt-vat'));
        self::assertSame('€ 121,00', self::normalized($summary->filter('.hive-receipt-total-value')->text()));
        self::assertSame(['Inclusief € 21,00 btw (21%)'], $summary->filter('.hive-receipt-tax-included li')->each(static fn (Crawler $line): string => self::normalized($line->text())));
    }

    public function testAConsumerIsNotToldAboutAZeroRate(): void
    {
        $summary = $this->render(self::receipt(
            self::line('Ticket', 12100, new TaxDecision(TaxCategory::Standard, 210000, TaxJurisdiction::country('NL'), TaxScheme::Origin, taxName: 'vat')),
            self::line('Book', 2000, new TaxDecision(TaxCategory::Zero, 0, TaxJurisdiction::country('NL'), TaxScheme::Origin, taxName: 'vat')),
        ), 'en');

        self::assertSame(['Including €21.00 VAT (21%)'], $summary->filter('.hive-receipt-tax-included li')->each(static fn (Crawler $line): string => $line->text()));
    }

    public function testAConsumerOfASellerWhoChargesNoVatIsToldTheExemption(): void
    {
        $summary = $this->render(self::receipt(self::line('Ticket', 10000, new TaxDecision(TaxCategory::Standard, 0, TaxJurisdiction::country('NL'), TaxScheme::Exempt, taxName: 'vat'))), 'en');

        self::assertSame(['VAT exempt'], $summary->filter('.hive-receipt-tax-included li')->each(static fn (Crawler $line): string => $line->text()));
        self::assertCount(0, $summary->filter('.hive-receipt-vat'));
    }

    public function testABusinessSeesSubtotalVatAndTotalInTheFormLocale(): void
    {
        $summary = $this->render(self::forBusiness(self::receipt(self::line('Ticket', 12100, new TaxDecision(TaxCategory::Standard, 210000, TaxJurisdiction::country('NL'), TaxScheme::Origin, taxName: 'vat')))), 'nl');

        self::assertSame(['Ticket', 'Subtotaal excl. btw', 'Btw 21%', 'Totaal'], self::labels($summary));
        self::assertStringContainsString('€ 100,00', self::normalized($summary->text()));
        self::assertStringContainsString('€ 21,00', self::normalized($summary->text()));
        self::assertSame('€ 121,00', self::normalized($summary->filter('.hive-receipt-total-value')->text()));
        self::assertCount(0, $summary->filter('.hive-receipt-tax-included'));
    }

    public function testASellerOutsideTheEuShowsTheTaxByItsOwnName(): void
    {
        $summary = $this->render(self::forBusiness(self::receipt(self::line('Ticket', 10888, new TaxDecision(TaxCategory::Standard, 88750, TaxJurisdiction::subdivision('US', 'NY'), TaxScheme::Origin)))), 'en');

        self::assertSame(['Ticket', 'Subtotal excl. tax', 'Tax 8.875%', 'Total'], self::labels($summary));
    }

    public function testAmountsHaveTheDecimalsOfTheirCurrency(): void
    {
        $yen = $this->render(new Receipt([new ReceiptLine('Ticket', 1500)], 1500, 'JPY'), 'en');
        self::assertSame('¥1,500', self::normalized($yen->filter('.hive-receipt-total-value')->text()));

        $dinar = $this->render(new Receipt([new ReceiptLine('Ticket', 12500)], 12500, 'KWD'), 'en');
        self::assertSame('KWD 12.500', self::normalized($dinar->filter('.hive-receipt-total-value')->text()));
    }

    public function testConsumerInAnotherEuCountryPaysThatCountrysRate(): void
    {
        $summary = $this->render(self::receipt(self::line('Ticket', 11900, new TaxDecision(TaxCategory::Standard, 190000, TaxJurisdiction::country('DE'), TaxScheme::Destination, taxName: 'vat'))), 'en');

        self::assertSame('Including €19.00 VAT (19%, Germany)', $summary->filter('.hive-receipt-tax-included li')->text());
        self::assertSame('€119.00', $summary->filter('.hive-receipt-total-value')->text());
        self::assertCount(0, $summary->filter('.hive-order-summary-note'));
    }

    public function testReverseChargeNamesItInsteadOfAZeroRate(): void
    {
        $summary = $this->render(self::forBusiness(self::receipt(self::line('Ticket', 10000, new TaxDecision(TaxCategory::Standard, 0, TaxJurisdiction::country('BE'), TaxScheme::ReverseCharge, taxName: 'vat')))), 'en');

        self::assertContains('VAT reverse-charged', self::labels($summary));
        self::assertNotContains('VAT 0%', self::labels($summary));
        self::assertStringContainsString('you account for the VAT in your own country', $summary->filter('.hive-order-summary-note')->text());
        self::assertSame('€100.00', $summary->filter('.hive-receipt-total-value')->text());
    }

    public function testDiscountSitsBetweenTheLinesAndTheSubtotal(): void
    {
        $tax = new TaxDecision(TaxCategory::Standard, 210000, TaxJurisdiction::country('NL'), TaxScheme::Origin, taxName: 'vat');
        $summary = $this->render(self::forBusiness(self::receipt(
            self::line('Ticket', 12100, $tax),
            new ReceiptLine('Discount (SPRING)', -2420, vatParts: [new VatPart($tax, -2420, -420)], discountCode: 'SPRING'),
        )), 'en');

        self::assertSame(['Ticket', 'Discount (SPRING)', 'Subtotal excl. VAT', 'VAT 21%', 'Total'], self::labels($summary));
        self::assertSame('-€24.20', $summary->filter('.hive-order-summary-discount .hive-receipt-line span')->last()->text());
        self::assertSame('€96.80', $summary->filter('.hive-receipt-total-value')->text());
    }

    public function testStatesAreSpelledOutAndASoldOutItemTakesFocus(): void
    {
        $summary = $this->render(self::receipt(new ReceiptLine('Ticket', 1000)), 'en', [
            new OrderSummaryNotice(OrderSummaryNoticeKind::VatNumberChecking),
            new OrderSummaryNotice(OrderSummaryNoticeKind::VatNumberInvalid),
            new OrderSummaryNotice(OrderSummaryNoticeKind::SoldOut, 'Lunch'),
            new OrderSummaryNotice(OrderSummaryNoticeKind::PriceChanged),
        ]);

        $notices = $summary->filter('.hive-order-summary-notice');
        self::assertCount(4, $notices);
        self::assertSame('status', $notices->eq(0)->attr('role'));
        self::assertStringContainsString('Checking your VAT number', $notices->eq(0)->text());
        self::assertSame('alert', $notices->eq(1)->attr('role'));
        self::assertSame('Lunch is sold out. Choose something else to continue.', $notices->eq(2)->text());
        self::assertSame('-1', $notices->eq(2)->attr('tabindex'));
        self::assertNotNull($notices->eq(2)->attr('data-hive-error-summary'));
        self::assertStringContainsString('A price changed', $notices->eq(3)->text());
    }

    public function testMarkupNeedsNoInlineStyleOrScript(): void
    {
        $summary = $this->render(self::receipt(self::line('Ticket', 12100, new TaxDecision(TaxCategory::Standard, 210000, TaxJurisdiction::country('NL'), TaxScheme::Origin, taxName: 'vat'))), 'en', [
            new OrderSummaryNotice(OrderSummaryNoticeKind::PriceChanged),
        ]);

        self::assertCount(0, $summary->filter('[style], script'));
        self::assertDoesNotMatchRegularExpression('/\son[a-z]+=/i', $summary->html());
    }

    /**
     * @param list<OrderSummaryNotice> $notices
     */
    private function render(Receipt $receipt, string $locale, array $notices = []): Crawler
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(LocaleAwareInterface::class, $translator);
        $translator->setLocale($locale);

        $html = $twig->render('@YiggleHive/pricing/order_summary/_order_summary.html.twig', [
            'receipt' => $receipt,
            'locale' => $locale,
            'notices' => $notices,
        ]);

        return new Crawler($html)->filter('.hive-order-summary');
    }

    private static function line(string $label, int $grossMinor, TaxDecision $tax): ReceiptLine
    {
        return new ReceiptLine($label, $grossMinor, vatParts: [VatPart::forLine($tax, $grossMinor, true)]);
    }

    private static function receipt(ReceiptLine ...$lines): Receipt
    {
        return new Receipt(array_values($lines), array_sum(array_map(static fn (ReceiptLine $line): int => $line->amountMinor, $lines)));
    }

    private static function forBusiness(Receipt $receipt): Receipt
    {
        return new Receipt($receipt->lines, $receipt->totalInMinor, $receipt->currency, BuyerKind::Business);
    }

    /**
     * @return list<string>
     */
    private static function labels(Crawler $summary): array
    {
        return $summary->filter('.hive-receipt-line > :first-child, .hive-receipt-total > :first-child')->each(
            static fn (Crawler $label): string => $label->text()
        );
    }

    private static function normalized(string $text): string
    {
        return str_replace("\u{a0}", ' ', $text);
    }
}
