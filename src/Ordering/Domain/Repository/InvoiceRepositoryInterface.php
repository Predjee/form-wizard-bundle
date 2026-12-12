<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Repository;

use Yiggle\Hive\Ordering\Domain\Model\InvoiceInterface;
use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;

/**
 * Issued invoices and credit notes.
 *
 * @internal
 */
interface InvoiceRepositoryInterface
{
    public function find(string $id): ?InvoiceInterface;

    /**
     * @return list<InvoiceInterface> oldest first
     */
    public function forOrder(OrderInterface $order): array;

    public function findByIssueKey(OrderInterface $order, string $issueKey): ?InvoiceInterface;

    /**
     * @param list<string> $submissionUuids
     * @return array<string, list<InvoiceInterface>> per submission uuid, oldest first; submissions without one are left out
     */
    public function forSubmissions(array $submissionUuids): array;

    public function existForForm(string $formUuid): bool;

    /**
     * Takes the next number of a series and stores the document `$create` builds with it, in one transaction: a
     * failure gives the number back, so numbers never repeat or skip.
     *
     * @param \Closure(int): InvoiceInterface $create receives the sequence number
     */
    public function issueNumbered(string $series, int $year, \Closure $create): InvoiceInterface;
}
