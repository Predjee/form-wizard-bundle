<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Privacy;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Application\Privacy\PersonalDataSectionInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * The invoices and credit notes of a submission in personal-data requests.
 *
 * @internal
 */
final readonly class InvoicePersonalDataSection implements PersonalDataSectionInterface
{
    public function __construct(
        private InvoiceRepositoryInterface $invoices,
    ) {
    }

    #[\Override]
    public function key(): string
    {
        return 'invoices';
    }

    #[\Override]
    public function label(): string
    {
        return 'Invoices';
    }

    #[\Override]
    public function summarize(WizardSubmissionInterface $submission): string
    {
        return implode(', ', array_map(
            static fn (Invoice $invoice): string => $invoice->getNumber(),
            $this->invoicesOf($submission),
        ));
    }

    #[\Override]
    public function export(WizardSubmissionInterface $submission): array
    {
        return array_map(static fn (Invoice $invoice): array => [
            'type' => $invoice->getType()->value,
            'number' => $invoice->getNumber(),
            'issuedAt' => $invoice->getIssuedAt()->format(\DATE_ATOM),
            'currency' => $invoice->getCurrency(),
            'netCents' => $invoice->getNetCents(),
            'taxCents' => $invoice->getTaxCents(),
            'totalCents' => $invoice->getTotalCents(),
            'customer' => $invoice->getCustomer(),
            'creditedInvoiceNumber' => $invoice->getCreditedInvoiceNumber(),
        ], $this->invoicesOf($submission));
    }

    /**
     * @return list<Invoice>
     */
    private function invoicesOf(WizardSubmissionInterface $submission): array
    {
        return $this->invoices->forSubmissions([$submission->getUuid()])[$submission->getUuid()] ?? [];
    }
}
