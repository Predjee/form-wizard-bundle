<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Domain\Model;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Application\Refund\RefundCalculator;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\CustomerTaxProfile;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\InvoiceType;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Refund;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\VatNumberCheck;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxScheme;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InvoiceFixtures;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\RefundFixtures;

final class InvoiceTest extends TestCase
{
    public function testTheBreakdownPerRateIsSummedFromTheStoredLines(): void
    {
        $invoice = Invoice::forOrder(InvoiceFixtures::order($this->submission()), InvoiceFixtures::completeShop(), '2027-00001', new \DateTimeImmutable('2027-03-01'));

        self::assertSame([
            [
                'rateBasisPoints' => 2100,
                'scheme' => 'domestic',
                'country' => 'NL',
                'netCents' => 1488,
                'taxCents' => 312,
                'grossCents' => 1800,
            ],
            [
                'rateBasisPoints' => 900,
                'scheme' => 'domestic',
                'country' => 'NL',
                'netCents' => 917,
                'taxCents' => 83,
                'grossCents' => 1000,
            ],
        ], $invoice->getVatBreakdown());
        self::assertSame(2405, $invoice->getNetCents());
        self::assertSame(395, $invoice->getTaxCents());
        self::assertSame(2800, $invoice->getTotalCents());
        self::assertSame($invoice->getTotalCents(), $invoice->getNetCents() + $invoice->getTaxCents());
        self::assertFalse($invoice->isReverseCharged());
    }

    public function testTheInvoiceKeepsASnapshotOfSellerAndCustomer(): void
    {
        $customer = new CustomerTaxProfile('BE', true, 'Klant BV', 'BE0123456789', VatNumberCheck::Confirmed);
        $invoice = Invoice::forOrder(InvoiceFixtures::order($this->submission(), $customer), InvoiceFixtures::completeShop(), '2027-00001', new \DateTimeImmutable('2027-03-01'));

        self::assertSame('Yiggle B.V.', $invoice->getSeller()['companyName']);
        self::assertSame('NL123456789B01', $invoice->getSeller()['vatNumber']);
        self::assertSame('NL91 ABNA 0417 1643 00', $invoice->getSeller()['iban']);
        self::assertSame([
            'country' => 'BE',
            'business' => true,
            'companyName' => 'Klant BV',
            'vatNumber' => 'BE0123456789',
        ], $invoice->getCustomer());
        self::assertSame('Ticket', $invoice->getLines()[0]['label']);
        self::assertSame(Invoice::INVOICE_KEY, $invoice->getIssueKey());
    }

    public function testAReverseChargedLineAsksForTheReverseChargeNote(): void
    {
        $customer = new CustomerTaxProfile('BE', true, 'Klant BV', 'BE0123456789', VatNumberCheck::Confirmed);
        $invoice = Invoice::forOrder(InvoiceFixtures::order($this->submission(), $customer, TaxScheme::ReverseCharge), InvoiceFixtures::completeShop(), '2027-00001', new \DateTimeImmutable('2027-03-01'));

        self::assertTrue($invoice->isReverseCharged());
        self::assertSame(0, $invoice->getTaxCents());
    }

    public function testACreditNoteNegatesTheInvoiceAndNamesIt(): void
    {
        $shop = InvoiceFixtures::completeShop();
        $invoice = Invoice::forOrder(InvoiceFixtures::order($this->submission()), $shop, '2027-00001', new \DateTimeImmutable('2027-03-01'));

        $credit = Invoice::creditNoteFor($invoice, $shop, '2027-00002', 'refund:payment', new \DateTimeImmutable('2027-03-05'));

        self::assertSame(InvoiceType::CreditNote, $credit->getType());
        self::assertSame('2027-00001', $credit->getCreditedInvoiceNumber());
        self::assertSame(-2800, $credit->getTotalCents());
        self::assertSame(-395, $credit->getTaxCents());
        self::assertSame(-312, $credit->getVatBreakdown()[0]['taxCents']);
        self::assertSame(2, $credit->getLines()[0]['quantity']);
        self::assertSame(-2000, $credit->getLines()[0]['grossCents']);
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
        $refund = new Refund($order, $payment, 1, 'dialog', $plan->amount->cents, $plan->lines, new \DateTimeImmutable('2027-03-05'));

        $credit = Invoice::creditNoteForRefund($invoice, $refund, $shop, '2027-00002', 'refund:' . $refund->getId(), new \DateTimeImmutable('2027-03-05'));

        self::assertSame(InvoiceType::CreditNote, $credit->getType());
        self::assertSame('2027-00001', $credit->getCreditedInvoiceNumber());
        self::assertSame(-1900, $credit->getTotalCents());
        self::assertSame(-(156 + 83), $credit->getTaxCents());
        self::assertSame(-1900, $credit->getNetCents() + $credit->getTaxCents());
        self::assertSame([1, 1], array_column($credit->getLines(), 'quantity'));
        self::assertSame([-900, -1000], array_column($credit->getLines(), 'unitPriceCents'));
        self::assertSame([-156, -83], array_column($credit->getVatBreakdown(), 'taxCents'));
    }

    public function testACreditNoteIsNotCreditedAgain(): void
    {
        $shop = InvoiceFixtures::completeShop();
        $invoice = Invoice::forOrder(InvoiceFixtures::order($this->submission()), $shop, '2027-00001', new \DateTimeImmutable('2027-03-01'));
        $credit = Invoice::creditNoteFor($invoice, $shop, '2027-00002', 'refund:payment', new \DateTimeImmutable('2027-03-05'));

        $this->expectException(\LogicException::class);
        Invoice::creditNoteFor($credit, $shop, '2027-00003', 'refund:again', new \DateTimeImmutable('2027-03-06'));
    }

    private function submission(): WizardSubmission
    {
        $submission = new WizardSubmission('submission');
        $submission->setForm(new WizardForm('form'));

        return $submission;
    }
}
