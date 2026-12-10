<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Yiggle\Hive\Ordering\Domain\Model\Invoice;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceInterface;
use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;
use Yiggle\Hive\Ordering\Domain\Repository\InvoiceRepositoryInterface;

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
    public function find(string $id): ?InvoiceInterface
    {
        return $this->em->find(Invoice::class, $id);
    }

    #[\Override]
    public function forOrder(OrderInterface $order): array
    {
        /** @var list<InvoiceInterface> $invoices */
        $invoices = $this->em->getRepository(Invoice::class)->findBy([
            'order' => $order->getId(),
        ], [
            'issuedAt' => 'ASC',
            'number' => 'ASC',
        ]);

        return $invoices;
    }

    #[\Override]
    public function findByIssueKey(OrderInterface $order, string $issueKey): ?InvoiceInterface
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

        /** @var list<array{0: InvoiceInterface, submissionUuid: string}> $rows */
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
    public function issueNumbered(string $series, int $year, \Closure $create): InvoiceInterface
    {
        $sequence = new InvoiceNumberSequence($this->em->getConnection());
        $sequence->prepare($series, $year);

        return $this->em->wrapInTransaction(function () use ($sequence, $series, $year, $create): InvoiceInterface {
            $invoice = $create($sequence->next($series, $year));
            $this->em->persist($invoice);
            $this->em->flush();

            return $invoice;
        });
    }
}
