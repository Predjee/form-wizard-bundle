<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Application\Invoice;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Yiggle\FormWizardBundle\Commerce\Application\Invoice\InvoiceIssuer;
use Yiggle\FormWizardBundle\Commerce\Domain\Event\CreditNoteIssuedEvent;
use Yiggle\FormWizardBundle\Commerce\Domain\Event\InvoiceIssuedEvent;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\InvoiceMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\ShopSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Shop\InvoiceNumberFormat;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryFormPaymentSettings;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryInvoices;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryShopSettings;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InvoiceFixtures;

final class InvoiceIssuerTest extends TestCase
{
    private InMemoryInvoices $invoices;

    private ?WizardForm $form = null;

    /**
     * @var list<object>
     */
    private array $events = [];

    public function testAPaidOrderGetsOneNumberedInvoice(): void
    {
        $order = $this->paidOrder();
        $issuer = $this->issuer($order);

        $invoice = $issuer->invoice($order);
        $again = $issuer->invoice($order);

        self::assertNotNull($invoice);
        self::assertSame('2027-00001', $invoice->getNumber());
        self::assertSame($invoice, $again);
        self::assertCount(1, $this->invoices->issued);
        self::assertCount(1, $this->events);
        self::assertInstanceOf(InvoiceIssuedEvent::class, $this->events[0]);
    }

    public function testNumbersFollowTheShopsFormatAndRunOn(): void
    {
        $shop = InvoiceFixtures::completeShop();
        $shop->changeInvoiceNumberFormat(new InvoiceNumberFormat('INV-', false, 4));
        $first = $this->paidOrder();
        $second = $this->paidOrder('second');
        $issuer = $this->issuer($first, $shop);

        self::assertSame('INV-0001', $issuer->invoice($first)?->getNumber());
        self::assertSame('INV-0002', $issuer->invoice($second)?->getNumber());
    }

    public function testNoInvoiceWhenTheFormSendsNone(): void
    {
        $order = $this->paidOrder();

        self::assertNull($this->issuer($order, mode: InvoiceMode::Off)->invoice($order));
        self::assertSame([], $this->invoices->issued);
    }

    public function testNoInvoiceWhileBusinessDetailsAreIncomplete(): void
    {
        $order = $this->paidOrder();

        self::assertNull($this->issuer($order, new ShopSettings())->invoice($order));
    }

    public function testNoInvoiceForAnUnpaidOrder(): void
    {
        $order = InvoiceFixtures::order($this->submission('unpaid'));

        self::assertNull($this->issuer($order)->invoice($order));
    }

    public function testARefundGetsOneCreditNoteWithTheNextNumber(): void
    {
        $order = $this->paidOrder();
        $issuer = $this->issuer($order);
        $issuer->invoice($order);

        $credit = $issuer->creditNote($order, 'refund:payment');
        $again = $issuer->creditNote($order, 'refund:payment');

        self::assertNotNull($credit);
        self::assertSame('2027-00002', $credit->getNumber());
        self::assertSame($credit, $again);
        self::assertInstanceOf(CreditNoteIssuedEvent::class, $this->events[1]);
    }

    public function testNoCreditNoteWithoutAnInvoice(): void
    {
        $order = $this->paidOrder();

        self::assertNull($this->issuer($order)->creditNote($order, 'refund:payment'));
    }

    private function paidOrder(string $uuid = 'submission'): Order
    {
        $order = InvoiceFixtures::order($this->submission($uuid));
        $order->followPayment(PaymentStatus::Completed, true, new \DateTimeImmutable('2027-03-01 10:05'));

        return $order;
    }

    private function submission(string $uuid): WizardSubmission
    {
        $submission = new WizardSubmission($uuid);
        $submission->setForm($this->form ??= new WizardForm('form'));

        return $submission;
    }

    private function issuer(Order $order, ?ShopSettings $shop = null, InvoiceMode $mode = InvoiceMode::OnPayment): InvoiceIssuer
    {
        $this->invoices = new InMemoryInvoices();
        $events = new EventDispatcher();
        foreach ([InvoiceIssuedEvent::class, CreditNoteIssuedEvent::class] as $event) {
            $events->addListener($event, function (object $event): void {
                $this->events[] = $event;
            });
        }

        return new InvoiceIssuer(
            $this->invoices,
            InMemoryFormPaymentSettings::with($order->getSubmission()->getForm(), new PaymentSettings(invoiceMode: $mode)),
            new InMemoryShopSettings($shop ?? InvoiceFixtures::completeShop()),
            $events,
            new MockClock('2027-03-01 10:05'),
        );
    }
}
