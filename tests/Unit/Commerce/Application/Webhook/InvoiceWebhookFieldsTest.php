<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Application\Webhook;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Application\Webhook\InvoiceWebhookFields;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryInvoices;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InvoiceFixtures;

final class InvoiceWebhookFieldsTest extends TestCase
{
    private InMemoryInvoices $invoices;

    private WizardForm $form;

    #[\Override]
    protected function setUp(): void
    {
        $this->invoices = new InMemoryInvoices();
        $this->form = new WizardForm('form');
    }

    public function testNumbersAreNullWithoutDocuments(): void
    {
        self::assertSame([
            'invoiceNumber' => null,
            'creditNoteNumber' => null,
        ], new InvoiceWebhookFields($this->invoices)->fields($this->submission('a')));
    }

    public function testTheInvoiceAndItsCreditNoteAreBothReported(): void
    {
        $submission = $this->submission('a');
        $this->creditNote($this->issue($submission, '2027-00001'), '2027-00002');

        self::assertSame([
            'invoiceNumber' => '2027-00001',
            'creditNoteNumber' => '2027-00002',
        ], new InvoiceWebhookFields($this->invoices)->fields($submission));
    }

    private function submission(string $uuid): WizardSubmission
    {
        $submission = new WizardSubmission($uuid);
        $submission->setForm($this->form);

        return $submission;
    }

    private function issue(WizardSubmission $submission, string $number, string $issuedAt = '2027-03-01'): Invoice
    {
        $invoice = Invoice::forOrder(InvoiceFixtures::order($submission), InvoiceFixtures::completeShop(), $number, new \DateTimeImmutable($issuedAt));
        $this->invoices->issued[] = $invoice;

        return $invoice;
    }

    private function creditNote(Invoice $invoice, string $number): void
    {
        $this->invoices->issued[] = Invoice::creditNoteFor($invoice, InvoiceFixtures::completeShop(), $number, 'refund-1', new \DateTimeImmutable('2027-04-01'));
    }
}
