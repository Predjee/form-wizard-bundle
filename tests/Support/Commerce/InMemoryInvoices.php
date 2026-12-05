<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Commerce;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\InvoiceRepositoryInterface;

final class InMemoryInvoices implements InvoiceRepositoryInterface
{
    /**
     * @var list<Invoice>
     */
    public array $issued = [];

    /**
     * @var array<string, int> last number per series and year
     */
    private array $sequences = [];

    #[\Override]
    public function find(string $id): ?Invoice
    {
        foreach ($this->issued as $invoice) {
            if ($invoice->getId() === $id) {
                return $invoice;
            }
        }

        return null;
    }

    #[\Override]
    public function forOrder(Order $order): array
    {
        return array_values(array_filter($this->issued, static fn (Invoice $invoice): bool => $invoice->getOrder() === $order));
    }

    #[\Override]
    public function findByIssueKey(Order $order, string $issueKey): ?Invoice
    {
        foreach ($this->forOrder($order) as $invoice) {
            if ($invoice->getIssueKey() === $issueKey) {
                return $invoice;
            }
        }

        return null;
    }

    #[\Override]
    public function forSubmissions(array $submissionUuids): array
    {
        $invoices = [];
        foreach ($this->issued as $invoice) {
            $uuid = $invoice->getOrder()?->getSubmission()->getUuid();
            if ($uuid !== null && \in_array($uuid, $submissionUuids, true)) {
                $invoices[$uuid][] = $invoice;
            }
        }

        return $invoices;
    }

    #[\Override]
    public function existForForm(string $formUuid): bool
    {
        foreach ($this->issued as $invoice) {
            if ($invoice->getOrder()?->getSubmission()->getForm()->getUuid() === $formUuid) {
                return true;
            }
        }

        return false;
    }

    #[\Override]
    public function issueNumbered(string $series, int $year, \Closure $create): Invoice
    {
        $key = $series . '|' . $year;
        $next = ($this->sequences[$key] ?? 0) + 1;
        $invoice = $create($next);
        $this->sequences[$key] = $next;
        $this->issued[] = $invoice;

        return $invoice;
    }
}
