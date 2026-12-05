<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Commerce;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\FormPaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\InvoiceMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\InvoiceType;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\WebhookEvent;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InvoiceFixtures;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Payment\TestPaymentProvider;
use Yiggle\FormWizardBundle\Webhook\Application\Payload\WebhookPayloadBuilder;

/**
 * FW-989a/c: a paid order gets one invoice, a repeated webhook none, a refund a credit note; the webhook reports both.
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
        self::assertSame(2800, $invoices[0]->getTotalCents());

        $provider->status = PaymentStatus::Refunded;
        $this->webhook();
        $this->webhook();

        $invoices = $this->invoices();
        self::assertCount(2, $invoices);
        self::assertSame(InvoiceType::CreditNote, $invoices[1]->getType());
        self::assertMatchesRegularExpression('/^\d{4}-00002$/', $invoices[1]->getNumber());
        self::assertSame(-2800, $invoices[1]->getTotalCents());
        self::assertSame($invoices[0]->getNumber(), $invoices[1]->getCreditedInvoiceNumber());

        $submission = $this->em->find(WizardSubmission::class, 'invoice-submission');
        self::assertNotNull($submission);
        $payloads = self::getContainer()->get(WebhookPayloadBuilder::class);
        self::assertInstanceOf(WebhookPayloadBuilder::class, $payloads);
        $payload = $payloads->build($submission, WebhookEvent::Completed, 'delivery');
        self::assertSame($invoices[0]->getNumber(), $payload['submission']['invoiceNumber'] ?? null);
        self::assertSame($invoices[1]->getNumber(), $payload['submission']['creditNoteNumber'] ?? null);
    }

    public function testAFormThatSendsNoInvoiceGetsNone(): void
    {
        $this->createOpenPayment(InvoiceMode::Off);
        $this->provider()->status = PaymentStatus::Completed;

        $this->webhook();

        self::assertSame([], $this->invoices());
    }

    private function createOpenPayment(InvoiceMode $mode): void
    {
        $this->client->disableReboot();
        $form = new WizardForm('invoice-wizard');
        $form->setTitle('Invoice wizard');
        $submission = new WizardSubmission('invoice-submission');
        $submission->setForm($form);
        $submission->setStatus(SubmissionStatus::AwaitingPayment);
        $payment = new SubmissionPayment($submission, 2800, 'EUR', 'test')->setProviderReference('tr_invoice');
        $this->em->persist($form);
        $this->em->persist($submission);
        $this->em->persist($payment);
        $this->em->persist(new FormPaymentSettings($form, new PaymentSettings(PaymentMode::Required, 'test', invoiceMode: $mode)));
        $this->em->persist(InvoiceFixtures::order($submission));
        $this->em->persist(InvoiceFixtures::completeShop());
        $this->em->flush();
    }

    private function provider(): TestPaymentProvider
    {
        $provider = self::getContainer()->get(TestPaymentProvider::class);
        self::assertInstanceOf(TestPaymentProvider::class, $provider);

        return $provider;
    }

    private function webhook(): void
    {
        $this->client->request('POST', '/wizard/webhook/test', [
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
