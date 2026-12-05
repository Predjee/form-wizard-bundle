<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Application\Export;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\FormWizardBundle\Commerce\Application\Export\InvoiceNumberExportColumns;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryInvoices;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InvoiceFixtures;

final class InvoiceNumberExportColumnsTest extends TestCase
{
    private InMemoryInvoices $invoices;

    private WizardForm $form;

    #[\Override]
    protected function setUp(): void
    {
        $this->invoices = new InMemoryInvoices();
        $this->form = new WizardForm('form');
    }

    public function testFormsWithoutInvoicesGetNoColumns(): void
    {
        self::assertSame([], $this->columns()->headers($this->form));
        self::assertSame([], $this->columns()->cells($this->form, [$this->submission('a')]));
    }

    public function testEachSubmissionGetsItsInvoiceAndCreditNoteNumbers(): void
    {
        $paid = $this->submission('paid');
        $refunded = $this->submission('refunded');
        $open = $this->submission('open');
        $this->issue($paid, '2027-00001');
        $this->creditNote($this->issue($refunded, '2027-00002'), '2027-00003');

        $columns = $this->columns();

        self::assertSame(['yiggle_form_wizard.commerce.csv.invoice_number', 'yiggle_form_wizard.commerce.csv.credit_note_number'], $columns->headers($this->form));
        self::assertSame([
            'paid' => [
                'yiggle_form_wizard.commerce.csv.invoice_number' => '2027-00001',
                'yiggle_form_wizard.commerce.csv.credit_note_number' => '',
            ],
            'refunded' => [
                'yiggle_form_wizard.commerce.csv.invoice_number' => '2027-00002',
                'yiggle_form_wizard.commerce.csv.credit_note_number' => '2027-00003',
            ],
            'open' => [
                'yiggle_form_wizard.commerce.csv.invoice_number' => '',
                'yiggle_form_wizard.commerce.csv.credit_note_number' => '',
            ],
        ], $columns->cells($this->form, [$paid, $refunded, $open]));
    }

    private function columns(): InvoiceNumberExportColumns
    {
        return new InvoiceNumberExportColumns($this->invoices, new IdentityTranslator());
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
