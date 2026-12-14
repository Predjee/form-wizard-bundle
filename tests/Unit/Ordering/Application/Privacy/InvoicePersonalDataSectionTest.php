<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Ordering\Application\Privacy;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Ordering\Application\Privacy\InvoicePersonalDataSection;
use Yiggle\Hive\Ordering\Domain\Model\Invoice;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Support\Ordering\InMemoryInvoices;
use Yiggle\Hive\Tests\Support\Ordering\InvoiceFixtures;

final class InvoicePersonalDataSectionTest extends TestCase
{
    private InMemoryInvoices $invoices;

    private Form $form;

    #[\Override]
    protected function setUp(): void
    {
        $this->invoices = new InMemoryInvoices();
        $this->form = new Form('form');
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
        self::assertSame(2800, $export[0]['totalMinor']);
        self::assertSame([
            'country' => 'NL',
            'business' => false,
            'companyName' => null,
            'taxId' => null,
            'name' => null,
            'street' => null,
            'postalCode' => null,
            'city' => null,
            'countryCode' => 'NL',
            'reference' => null,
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

    private function submission(string $uuid): Submission
    {
        return new Submission($this->form, $uuid);
    }

    private function issue(Submission $submission, string $number, string $issuedAt = '2027-03-01'): Invoice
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
