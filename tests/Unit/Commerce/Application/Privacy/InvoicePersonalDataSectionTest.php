<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Application\Privacy;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Application\Privacy\InvoicePersonalDataSection;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryInvoices;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InvoiceFixtures;

final class InvoicePersonalDataSectionTest extends TestCase
{
    private InMemoryInvoices $invoices;

    private WizardForm $form;

    #[\Override]
    protected function setUp(): void
    {
        $this->invoices = new InMemoryInvoices();
        $this->form = new WizardForm('form');
    }

    public function testTheDocumentsOfASubmissionAreSummarisedAndExported(): void
    {
        $submission = $this->submission('a');
        $this->creditNote($this->issue($submission, '2027-00001'), '2027-00002');
        $section = new InvoicePersonalDataSection($this->invoices);

        self::assertSame('2027-00001, 2027-00002', $section->summarize($submission));

        $export = $section->export($submission);
        self::assertCount(2, $export);
        self::assertSame('invoice', $export[0]['type']);
        self::assertSame(2800, $export[0]['totalCents']);
        self::assertSame([
            'country' => 'NL',
            'business' => false,
            'companyName' => null,
            'vatNumber' => null,
        ], $export[0]['customer']);
        self::assertSame('credit_note', $export[1]['type']);
        self::assertSame('2027-00001', $export[1]['creditedInvoiceNumber']);
    }

    public function testASubmissionWithoutDocumentsHasAnEmptySection(): void
    {
        $section = new InvoicePersonalDataSection($this->invoices);

        self::assertSame('', $section->summarize($this->submission('a')));
        self::assertSame([], $section->export($this->submission('a')));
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
