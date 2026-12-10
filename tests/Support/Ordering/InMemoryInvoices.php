<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Ordering;

use Yiggle\Hive\Ordering\Domain\Model\InvoiceInterface;
use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;
use Yiggle\Hive\Ordering\Domain\Repository\InvoiceRepositoryInterface;

final class InMemoryInvoices implements InvoiceRepositoryInterface
{
    /**
     * @var list<InvoiceInterface>
     */
    public array $issued = [];

    /**
     * @var array<string, int> last number per series and year
     */
    private array $sequences = [];

    #[\Override]
    public function find(string $id): ?InvoiceInterface
    {
        foreach ($this->issued as $invoice) {
            if ($invoice->getId() === $id) {
                return $invoice;
            }
        }

        return null;
    }

    #[\Override]
    public function forOrder(OrderInterface $order): array
    {
        return array_values(array_filter($this->issued, static fn (InvoiceInterface $invoice): bool => $invoice->getOrder() === $order));
    }

    #[\Override]
    public function findByIssueKey(OrderInterface $order, string $issueKey): ?InvoiceInterface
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
        return array_any($this->issued, fn (InvoiceInterface $invoice): bool => $invoice->getOrder()?->getSubmission()->getForm()->getUuid() === $formUuid);
    }

    #[\Override]
    public function issueNumbered(string $series, int $year, \Closure $create): InvoiceInterface
    {
        $key = $series . '|' . $year;
        $next = ($this->sequences[$key] ?? 0) + 1;
        $invoice = $create($next);
        $this->sequences[$key] = $next;
        $this->issued[] = $invoice;

        return $invoice;
    }
}
