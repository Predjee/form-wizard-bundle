<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Ordering;

use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Webhook\WebhookEvent;
use Yiggle\Hive\Notification\Application\Webhook\Payload\WebhookPayloadBuilder;
use Yiggle\Hive\Ordering\Application\Invoice\MissedInvoices;
use Yiggle\Hive\Ordering\Domain\Model\Invoice;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceMode;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceType;
use Yiggle\Hive\Ordering\Domain\Model\ShopSettings;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Kernel\Payment\TestPaymentProvider;
use Yiggle\Hive\Tests\Support\Ordering\InvoiceFixtures;

/**
 * A paid order gets one invoice, a repeated webhook none, a refund a credit note; the webhook reports both. An order
 * paid while a business detail was missing gets its invoice once the detail is filled in.
 */
final class InvoiceIssuingFunctionalTest extends FunctionalTestCase
{
    public function testAPaidSubmissionGetsOneInvoiceAndARefundACreditNote(): void
    {
        $this->createOpenPayment(InvoiceMode::OnPayment);
        $provider = $this->provider();

        $provider->status = PaymentStatus::Completed;
        $this->webhook();
        $this->webhook();

        $invoices = $this->invoices();
        self::assertCount(1, $invoices);
        self::assertSame(InvoiceType::Invoice, $invoices[0]->getType());
        self::assertMatchesRegularExpression('/^\d{4}-00001$/', $invoices[0]->getNumber());
        self::assertSame(2800, $invoices[0]->getTotalMinor());

        $provider->status = PaymentStatus::Refunded;
        $this->webhook();
        $this->webhook();

        $invoices = $this->invoices();
        self::assertCount(2, $invoices);
        self::assertSame(InvoiceType::CreditNote, $invoices[1]->getType());
        self::assertMatchesRegularExpression('/^\d{4}-00002$/', $invoices[1]->getNumber());
        self::assertSame(-2800, $invoices[1]->getTotalMinor());
        self::assertSame($invoices[0]->getNumber(), $invoices[1]->getCreditedInvoiceNumber());

        $submission = $this->em->find(Submission::class, 'invoice-submission');
        self::assertNotNull($submission);
        $payloads = self::getContainer()->get(WebhookPayloadBuilder::class);
        self::assertInstanceOf(WebhookPayloadBuilder::class, $payloads);
        $payload = $payloads->build($submission, WebhookEvent::Completed, 'delivery');
        self::assertSame($invoices[0]->getNumber(), $payload['submission']['invoiceNumber'] ?? null);
        self::assertSame($invoices[1]->getNumber(), $payload['submission']['creditNoteNumber'] ?? null);
    }

    public function testAnOrderPaidWhileABusinessDetailWasMissingGetsItsInvoiceOnceTheDetailIsFilledIn(): void
    {
        $shop = InvoiceFixtures::completeShop();
        $shop->changeIban(null);
        $this->createOpenPayment(InvoiceMode::OnPayment, $shop);
        $this->provider()->status = PaymentStatus::Completed;
        $this->webhook();

        self::assertSame([], $this->invoices());
        self::assertSame(1, $this->missedInvoices()->count());

        $this->client->request('PUT', '/admin/api/hive/shop-settings/shop', server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode([
            'iban' => 'NL91 ABNA 0417 1643 00',
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();

        $invoices = $this->invoices();
        self::assertCount(1, $invoices);
        self::assertSame(InvoiceType::Invoice, $invoices[0]->getType());
        self::assertSame(0, $this->missedInvoices()->count());
        self::assertSame(0, $this->missedInvoices()->issue(), 'Issuing again gives no second invoice.');
    }

    public function testAFormThatSendsNoInvoiceGetsNone(): void
    {
        $this->createOpenPayment(InvoiceMode::Off);
        $this->provider()->status = PaymentStatus::Completed;

        $this->webhook();

        self::assertSame([], $this->invoices());
    }

    private function createOpenPayment(InvoiceMode $mode, ?ShopSettings $shop = null): void
    {
        $this->client->disableReboot();
        $form = new Form('invoice-wizard');
        $form->rename('Invoice wizard');
        $submission = new Submission($form, 'invoice-submission');
        $submission->awaitPayment();
        $payment = new SubmissionPayment($submission, 2800, 'EUR', 'test')->recordCheckout('tr_invoice');
        $this->em->persist($form);
        $this->em->persist($submission);
        $this->em->persist($payment);
        $this->em->persist(new FormPaymentSettings($form, new PaymentSettings(PaymentMode::Online, 'test', invoiceMode: $mode)));
        $this->em->persist(InvoiceFixtures::order($submission));
        $this->em->persist($shop ?? InvoiceFixtures::completeShop());
        $this->em->flush();
    }

    private function missedInvoices(): MissedInvoices
    {
        $missedInvoices = self::getContainer()->get(MissedInvoices::class);
        self::assertInstanceOf(MissedInvoices::class, $missedInvoices);

        return $missedInvoices;
    }

    private function provider(): TestPaymentProvider
    {
        $provider = self::getContainer()->get(TestPaymentProvider::class);
        self::assertInstanceOf(TestPaymentProvider::class, $provider);

        return $provider;
    }

    private function webhook(): void
    {
        $this->client->request('POST', '/_hive/webhook/test', [
            'id' => 'tr_invoice',
        ]);
        self::assertResponseIsSuccessful();
    }

    /**
     * @return list<Invoice>
     */
    private function invoices(): array
    {
        $this->em->clear();

        /** @var list<Invoice> $invoices */
        $invoices = $this->em->getRepository(Invoice::class)->findBy([], [
            'number' => 'ASC',
        ]);

        return $invoices;
    }
}
