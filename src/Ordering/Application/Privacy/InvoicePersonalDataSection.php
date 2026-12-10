<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Privacy;

use Yiggle\Hive\Ordering\Domain\Model\InvoiceInterface;
use Yiggle\Hive\Ordering\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\Hive\Submission\Application\Privacy\PersonalDataSectionInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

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
    public function summarize(SubmissionInterface $submission): string
    {
        return implode(', ', array_map(
            static fn (InvoiceInterface $invoice): string => $invoice->getNumber(),
            $this->invoicesOf($submission),
        ));
    }

    #[\Override]
    public function export(SubmissionInterface $submission): array
    {
        return array_map(static fn (InvoiceInterface $invoice): array => [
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
     * @return list<InvoiceInterface>
     */
    private function invoicesOf(SubmissionInterface $submission): array
    {
        return $this->invoices->forSubmissions([$submission->getUuid()])[$submission->getUuid()] ?? [];
    }
}
