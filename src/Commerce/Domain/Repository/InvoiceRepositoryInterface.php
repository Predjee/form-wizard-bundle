<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Repository;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;

/**
 * Issued invoices and credit notes.
 *
 * @internal
 */
interface InvoiceRepositoryInterface
{
    public function find(string $id): ?Invoice;

    /**
     * @return list<Invoice> oldest first
     */
    public function forOrder(Order $order): array;

    public function findByIssueKey(Order $order, string $issueKey): ?Invoice;

    /**
     * @param list<string> $submissionUuids
     * @return array<string, list<Invoice>> per submission uuid, oldest first; submissions without one are left out
     */
    public function forSubmissions(array $submissionUuids): array;

    public function existForForm(string $formUuid): bool;

    /**
     * Takes the next number of a series and stores the document `$create` builds with it, in one transaction: a
     * failure gives the number back, so numbers never repeat or skip.
     *
     * @param \Closure(int): Invoice $create receives the sequence number
     */
    public function issueNumbered(string $series, int $year, \Closure $create): Invoice;
}
