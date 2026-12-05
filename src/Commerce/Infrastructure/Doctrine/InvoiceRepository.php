<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\InvoiceRepositoryInterface;

/**
 * @internal
 */
final readonly class InvoiceRepository implements InvoiceRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    #[\Override]
    public function find(string $id): ?Invoice
    {
        return $this->em->find(Invoice::class, $id);
    }

    #[\Override]
    public function forOrder(Order $order): array
    {
        /** @var list<Invoice> $invoices */
        $invoices = $this->em->getRepository(Invoice::class)->findBy([
            'order' => $order->getId(),
        ], [
            'issuedAt' => 'ASC',
            'number' => 'ASC',
        ]);

        return $invoices;
    }

    #[\Override]
    public function findByIssueKey(Order $order, string $issueKey): ?Invoice
    {
        return $this->em->getRepository(Invoice::class)->findOneBy([
            'order' => $order->getId(),
            'issueKey' => $issueKey,
        ]);
    }

    #[\Override]
    public function forSubmissions(array $submissionUuids): array
    {
        if ($submissionUuids === []) {
            return [];
        }

        /** @var list<array{0: Invoice, submissionUuid: string}> $rows */
        $rows = $this->em->createQueryBuilder()
            ->select('invoice', 'IDENTITY(o.submission) AS submissionUuid')
            ->from(Invoice::class, 'invoice')
            ->join('invoice.order', 'o')
            ->where('o.submission IN (:uuids)')
            ->setParameter('uuids', $submissionUuids)
            ->orderBy('invoice.issuedAt', 'ASC')
            ->addOrderBy('invoice.number', 'ASC')
            ->getQuery()
            ->getResult();

        $invoices = [];
        foreach ($rows as $row) {
            $invoices[$row['submissionUuid']][] = $row[0];
        }

        return $invoices;
    }

    #[\Override]
    public function existForForm(string $formUuid): bool
    {
        $found = $this->em->createQueryBuilder()
            ->select('invoice.id')
            ->from(Invoice::class, 'invoice')
            ->join('invoice.order', 'o')
            ->join('o.submission', 'submission')
            ->where('IDENTITY(submission.form) = :form')
            ->setParameter('form', $formUuid)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $found !== null;
    }

    #[\Override]
    public function issueNumbered(string $series, int $year, \Closure $create): Invoice
    {
        $sequence = new InvoiceNumberSequence($this->em->getConnection());
        $sequence->prepare($series, $year);

        return $this->em->wrapInTransaction(function () use ($sequence, $series, $year, $create): Invoice {
            $invoice = $create($sequence->next($series, $year));
            $this->em->persist($invoice);
            $this->em->flush();

            return $invoice;
        });
    }
}
