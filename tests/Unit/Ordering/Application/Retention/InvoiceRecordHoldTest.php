<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Ordering\Application\Retention;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Ordering\Application\Retention\InvoiceRecordHold;
use Yiggle\Hive\Ordering\Domain\Model\Invoice;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmission;
use Yiggle\Hive\Tests\Support\Ordering\InMemoryInvoices;
use Yiggle\Hive\Tests\Support\Ordering\InvoiceFixtures;

final class InvoiceRecordHoldTest extends TestCase
{
    private InMemoryInvoices $invoices;

    private WizardForm $form;

    #[\Override]
    protected function setUp(): void
    {
        $this->invoices = new InMemoryInvoices();
        $this->form = new WizardForm('form');
    }

    public function testASubmissionIsHeldWhileItsInvoiceIsWithinTheFiscalPeriod(): void
    {
        $submission = $this->submission('a');
        $this->issue($submission, '2027-00001', '2027-03-01');
        $hold = fn (string $now): InvoiceRecordHold => new InvoiceRecordHold($this->invoices, new MockClock($now), 7);

        self::assertTrue($hold('2034-02-28')->holds($submission));
        self::assertFalse($hold('2034-03-02')->holds($submission));
    }

    public function testASubmissionWithoutInvoiceIsNotHeld(): void
    {
        self::assertFalse(new InvoiceRecordHold($this->invoices, new MockClock('2027-03-01'))->holds($this->submission('a')));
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
}
