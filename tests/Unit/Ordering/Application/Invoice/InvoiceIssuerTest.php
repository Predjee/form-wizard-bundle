<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Ordering\Application\Invoice;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Ordering\Application\Invoice\InvoiceIssuer;
use Yiggle\Hive\Ordering\Domain\Event\CreditNoteIssuedEvent;
use Yiggle\Hive\Ordering\Domain\Event\InvoiceIssuedEvent;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceMode;
use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Ordering\Domain\Model\ShopSettings;
use Yiggle\Hive\Ordering\Domain\Shop\InvoiceNumberFormat;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Support\Ordering\InMemoryInvoices;
use Yiggle\Hive\Tests\Support\Ordering\InMemoryOrdersOwedAnInvoice;
use Yiggle\Hive\Tests\Support\Ordering\InMemoryShopSettings;
use Yiggle\Hive\Tests\Support\Ordering\InvoiceFixtures;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;

final class InvoiceIssuerTest extends TestCase
{
    private InMemoryInvoices $invoices;

    private InMemoryOrdersOwedAnInvoice $owed;

    private ?Form $form = null;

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
        self::assertFalse($order->owesInvoice());
    }

    public function testWhileBusinessDetailsAreIncompleteThePaidOrderIsStoredAsOwedAnInvoice(): void
    {
        $order = $this->paidOrder();

        self::assertNull($this->issuer($order, new ShopSettings())->invoice($order));
        self::assertTrue($order->owesInvoice());
        self::assertSame([$order], array_values($this->owed->saved));
    }

    public function testAMissedInvoiceIsIssuedOnceDatedWhenIssuedEvenWhenTheFormNoLongerSendsOne(): void
    {
        $order = $this->paidOrder();
        $order->oweInvoice();
        $issuer = $this->issuer($order, mode: InvoiceMode::Off, now: '2027-04-02 09:00');

        $invoice = $issuer->missedInvoice($order);

        self::assertNotNull($invoice);
        self::assertSame($invoice, $issuer->missedInvoice($order));
        self::assertSame('2027-04-02', $invoice->getIssuedAt()->format('Y-m-d'));
        self::assertCount(1, $this->invoices->issued);
    }

    public function testAnOrderOwedNoInvoiceMissesNone(): void
    {
        $order = $this->paidOrder();

        self::assertNull($this->issuer($order)->missedInvoice($order));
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
        $submission = $this->submission($uuid);
        $order = InvoiceFixtures::order($submission);
        $payment = new SubmissionPayment($submission, 2800, 'EUR', 'test');
        $payment->transitionTo(PaymentStatus::Completed);
        $order->followPayment($payment, true, new \DateTimeImmutable('2027-03-01 10:05'));

        return $order;
    }

    private function submission(string $uuid): Submission
    {
        return new Submission($this->form ??= new Form('form'), $uuid);
    }

    private function issuer(Order $order, ?ShopSettings $shop = null, InvoiceMode $mode = InvoiceMode::OnPayment, string $now = '2027-03-01 10:05'): InvoiceIssuer
    {
        $this->invoices = new InMemoryInvoices();
        $this->owed = new InMemoryOrdersOwedAnInvoice($this->invoices);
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
            $this->owed,
            $events,
            new MockClock($now),
        );
    }
}
