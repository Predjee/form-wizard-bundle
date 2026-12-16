<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Ordering\Domain\Model;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Ordering\Application\Refund\RefundCalculator;
use Yiggle\Hive\Ordering\Domain\Model\BillingDetails;
use Yiggle\Hive\Ordering\Domain\Model\Invoice;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceType;
use Yiggle\Hive\Ordering\Domain\Model\Refund;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;
use Yiggle\Hive\Tax\Domain\Model\TaxIdCheck;
use Yiggle\Hive\Tests\Support\Ordering\InvoiceFixtures;
use Yiggle\Hive\Tests\Support\Ordering\RefundFixtures;

final class InvoiceTest extends TestCase
{
    public function testTheBreakdownPerRateIsSummedFromTheStoredLines(): void
    {
        $invoice = Invoice::forOrder(InvoiceFixtures::order($this->submission()), InvoiceFixtures::completeShop(), '2027-00001', new \DateTimeImmutable('2027-03-01'));

        self::assertSame([
            [
                'ratePpm' => 210000,
                'scheme' => 'origin',
                'jurisdiction' => 'NL',
                'name' => 'tax',
                'code' => 'S',
                'exemptionReason' => null,
                'netMinor' => 1488,
                'taxMinor' => 312,
                'grossMinor' => 1800,
            ],
            [
                'ratePpm' => 90000,
                'scheme' => 'origin',
                'jurisdiction' => 'NL',
                'name' => 'tax',
                'code' => 'S',
                'exemptionReason' => null,
                'netMinor' => 917,
                'taxMinor' => 83,
                'grossMinor' => 1000,
            ],
        ], $invoice->getTaxBreakdown());
        self::assertSame(2405, $invoice->getNetMinor());
        self::assertSame(395, $invoice->getTaxMinor());
        self::assertSame(2800, $invoice->getTotalMinor());
        self::assertSame($invoice->getTotalMinor(), $invoice->getNetMinor() + $invoice->getTaxMinor());
        self::assertFalse($invoice->isReverseCharged());
    }

    public function testTheInvoiceKeepsASnapshotOfSellerAndCustomer(): void
    {
        $customer = new CustomerTaxProfile('BE', true, 'Klant BV', 'BE0123456789', TaxIdCheck::Verified);
        $invoice = Invoice::forOrder(InvoiceFixtures::order($this->submission(), $customer), InvoiceFixtures::completeShop(), '2027-00001', new \DateTimeImmutable('2027-03-01'));

        self::assertSame('Yiggle B.V.', $invoice->getSeller()['companyName']);
        self::assertSame('NL123456789B01', $invoice->getSeller()['taxNumber']);
        self::assertSame('NL91 ABNA 0417 1643 00', $invoice->getSeller()['iban']);
        self::assertSame([
            'country' => 'BE',
            'business' => true,
            'companyName' => 'Klant BV',
            'taxId' => 'BE0123456789',
            'name' => null,
            'street' => null,
            'postalCode' => null,
            'city' => null,
            'countryCode' => 'BE',
            'reference' => null,
        ], $invoice->getCustomer());
        self::assertSame('Ticket', $invoice->getLines()[0]['label']);
        self::assertSame(Invoice::INVOICE_KEY, $invoice->getIssueKey());
    }

    public function testAReverseChargedLineAsksForTheReverseChargeNote(): void
    {
        $customer = new CustomerTaxProfile('BE', true, 'Klant BV', 'BE0123456789', TaxIdCheck::Verified);
        $invoice = Invoice::forOrder(InvoiceFixtures::order($this->submission(), $customer, TaxScheme::ReverseCharge), InvoiceFixtures::completeShop(), '2027-00001', new \DateTimeImmutable('2027-03-01'));

        self::assertTrue($invoice->isReverseCharged());
        self::assertSame(0, $invoice->getTaxMinor());
    }

    public function testABusinessInvoiceAndItsCreditNoteHoldTheBuyersAddressAndReference(): void
    {
        $shop = InvoiceFixtures::completeShop();
        $customer = new CustomerTaxProfile(business: true, companyName: 'Klant BV', taxId: 'NL987654321B01', taxIdCheck: TaxIdCheck::Verified);
        $billing = new BillingDetails('Ada Jansen', 'Kerkstraat 12', '3511 AB', 'Utrecht', 'PO-4711');
        $invoice = Invoice::forOrder(InvoiceFixtures::order($this->submission(), $customer, billing: $billing), $shop, '2027-00001', new \DateTimeImmutable('2027-03-01'));
        $credit = Invoice::creditNoteFor($invoice, $shop, '2027-00002', 'refund:payment', new \DateTimeImmutable('2027-03-05'));

        foreach ([$invoice, $credit] as $document) {
            $buyer = $document->getCustomer();
            self::assertSame('Klant BV', $buyer['companyName']);
            self::assertSame('NL987654321B01', $buyer['taxId']);
            self::assertSame('Kerkstraat 12', $buyer['street'] ?? null);
            self::assertSame('3511 AB', $buyer['postalCode'] ?? null);
            self::assertSame('Utrecht', $buyer['city'] ?? null);
            self::assertSame('NL', $buyer['countryCode'] ?? null);
            self::assertNull($buyer['country']);
            self::assertSame('PO-4711', $buyer['reference'] ?? null);
        }
    }

    public function testABusinessInvoiceHoldsEveryMandatoryEn16931Term(): void
    {
        $shop = InvoiceFixtures::completeShop();
        $shop->changeChamberOfCommerceNumber('40123456');
        $customer = new CustomerTaxProfile('BE', true, 'Klant BV', 'BE0123456789', TaxIdCheck::Verified);
        $billing = new BillingDetails(null, 'Grote Markt 1', '1000', 'Brussel', 'PO-4711');
        $invoice = Invoice::forOrder(InvoiceFixtures::order($this->submission(), $customer, TaxScheme::ReverseCharge, $billing), $shop, '2027-00001', new \DateTimeImmutable('2027-03-01'));
        $credit = Invoice::creditNoteFor($invoice, $shop, '2027-00002', 'refund:payment', new \DateTimeImmutable('2027-03-05'));

        foreach ([$invoice, $credit] as $document) {
            $seller = $document->getSeller();
            $buyer = $document->getCustomer();
            self::assertNotSame('', $document->getNumber());
            self::assertSame('EUR', $document->getCurrency());
            self::assertSame(['Yiggle B.V.', 'Damrak 1', '1012 LG', 'Amsterdam', 'NL'], [$seller['companyName'], $seller['address'], $seller['postalCode'], $seller['city'], $seller['country']]);
            self::assertSame('NL123456789B01', $seller['taxNumber']);
            self::assertSame('0106:40123456', $seller['electronicAddress'] ?? null);
            self::assertSame(['Klant BV', 'BE0123456789', 'BE'], [$buyer['companyName'], $buyer['taxId'], $buyer['countryCode'] ?? null]);
            self::assertSame(['Grote Markt 1', '1000', 'Brussel', 'PO-4711'], [$buyer['street'] ?? null, $buyer['postalCode'] ?? null, $buyer['city'] ?? null, $buyer['reference'] ?? null]);
            foreach ($document->getLines() as $line) {
                self::assertNotSame('', $line['label']);
                self::assertSame(Invoice::UNIT_CODE, $line['unitCode'] ?? null);
                self::assertSame('AE', $line['tax']['code'] ?? null);
                self::assertSame('VATEX-EU-AE', $line['tax']['exemptionReason'] ?? null);
            }
            foreach ($document->getTaxBreakdown() as $row) {
                self::assertSame(['AE', 'VATEX-EU-AE'], [$row['code'] ?? null, $row['exemptionReason'] ?? null]);
            }
        }
        self::assertSame('2027-00001', $credit->getCreditedInvoiceNumber());
    }

    public function testAConsumerInvoiceHoldsTheConsumersNameAndCountry(): void
    {
        $billing = new BillingDetails('Ada Jansen');
        $invoice = Invoice::forOrder(InvoiceFixtures::order($this->submission(), new CustomerTaxProfile(), billing: $billing), InvoiceFixtures::completeShop(), '2027-00001', new \DateTimeImmutable('2027-03-01'));

        self::assertFalse($invoice->getCustomer()['business']);
        self::assertSame('Ada Jansen', $invoice->getCustomer()['name'] ?? null);
        self::assertSame('NL', $invoice->getCustomer()['countryCode'] ?? null);
        self::assertNull($invoice->getCustomer()['reference'] ?? null);
    }

    public function testEveryLineCarriesItsEInvoiceVatCategoryAndUnit(): void
    {
        $customer = new CustomerTaxProfile('BE', true, 'Klant BV', 'BE0123456789', TaxIdCheck::Verified);
        $invoice = Invoice::forOrder(InvoiceFixtures::order($this->submission(), $customer, TaxScheme::ReverseCharge), InvoiceFixtures::completeShop(), '2027-00001', new \DateTimeImmutable('2027-03-01'));

        $line = $invoice->getLines()[0];
        self::assertSame(Invoice::UNIT_CODE, $line['unitCode'] ?? null);
        self::assertSame('AE', $line['tax']['code'] ?? null);
        self::assertSame('VATEX-EU-AE', $line['tax']['exemptionReason'] ?? null);
        self::assertSame('AE', $invoice->getTaxBreakdown()[0]['code'] ?? null);
        self::assertSame('VATEX-EU-AE', $invoice->getTaxBreakdown()[0]['exemptionReason'] ?? null);
    }

    public function testACreditNoteNegatesTheInvoiceAndNamesIt(): void
    {
        $shop = InvoiceFixtures::completeShop();
        $invoice = Invoice::forOrder(InvoiceFixtures::order($this->submission()), $shop, '2027-00001', new \DateTimeImmutable('2027-03-01'));

        $credit = Invoice::creditNoteFor($invoice, $shop, '2027-00002', 'refund:payment', new \DateTimeImmutable('2027-03-05'));

        self::assertSame(InvoiceType::CreditNote, $credit->getType());
        self::assertSame('2027-00001', $credit->getCreditedInvoiceNumber());
        self::assertSame(-2800, $credit->getTotalMinor());
        self::assertSame(-395, $credit->getTaxMinor());
        self::assertSame(-312, $credit->getTaxBreakdown()[0]['taxMinor']);
        self::assertSame(2, $credit->getLines()[0]['quantity']);
        self::assertSame(-2000, $credit->getLines()[0]['grossMinor']);
        self::assertSame('S', $credit->getLines()[0]['tax']['code'] ?? null);
        self::assertSame('S', $credit->getTaxBreakdown()[0]['code'] ?? null);
    }

    public function testAPartialCreditNoteCreditsTheRefundedLinesOnly(): void
    {
        [$order, $payment] = RefundFixtures::paidOrder();
        $shop = InvoiceFixtures::completeShop();
        $invoice = Invoice::forOrder($order, $shop, '2027-00001', new \DateTimeImmutable('2027-03-01'));
        $plan = RefundCalculator::plan($order, [], [
            RefundFixtures::TICKETS => 1,
            RefundFixtures::BOOK => 1,
        ]);
        $refund = new Refund($order, $payment, 1, 'dialog', $plan->amount->minor, $plan->lines, new \DateTimeImmutable('2027-03-05'));

        $credit = Invoice::creditNoteForRefund($invoice, $refund, $shop, '2027-00002', 'refund:' . $refund->getId(), new \DateTimeImmutable('2027-03-05'));

        self::assertSame(InvoiceType::CreditNote, $credit->getType());
        self::assertSame('2027-00001', $credit->getCreditedInvoiceNumber());
        self::assertSame(-1900, $credit->getTotalMinor());
        self::assertSame(-(156 + 83), $credit->getTaxMinor());
        self::assertSame(-1900, $credit->getNetMinor() + $credit->getTaxMinor());
        self::assertSame([1, 1], array_column($credit->getLines(), 'quantity'));
        self::assertSame([-900, -1000], array_column($credit->getLines(), 'unitPriceMinor'));
        self::assertSame([-156, -83], array_column($credit->getTaxBreakdown(), 'taxMinor'));
    }

    public function testACreditNoteIsNotCreditedAgain(): void
    {
        $shop = InvoiceFixtures::completeShop();
        $invoice = Invoice::forOrder(InvoiceFixtures::order($this->submission()), $shop, '2027-00001', new \DateTimeImmutable('2027-03-01'));
        $credit = Invoice::creditNoteFor($invoice, $shop, '2027-00002', 'refund:payment', new \DateTimeImmutable('2027-03-05'));

        $this->expectException(\LogicException::class);
        Invoice::creditNoteFor($credit, $shop, '2027-00003', 'refund:again', new \DateTimeImmutable('2027-03-06'));
    }

    private function submission(): Submission
    {
        return new Submission(new Form('form'), 'submission');
    }
}
