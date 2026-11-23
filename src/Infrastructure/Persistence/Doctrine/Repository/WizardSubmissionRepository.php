<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Persistence\Doctrine\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\FormWizardBundle\Application\Contract\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Application\Export\SubmissionExportFilter;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Domain\Entity\SentNotification;
use Yiggle\FormWizardBundle\Domain\Entity\WizardSubmission;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;

/**
 * @internal
 * @extends ServiceEntityRepository<WizardSubmission>
 */
final class WizardSubmissionRepository extends ServiceEntityRepository implements WizardSubmissionRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WizardSubmission::class);
    }

    public function save(WizardSubmissionInterface $submission, bool $flush = true): void
    {
        if (! $submission instanceof WizardSubmission) {
            throw new \InvalidArgumentException('Expected concrete WizardSubmission entity.');
        }

        $this->getEntityManager()->persist($submission);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findByUuid(string $uuid): ?WizardSubmissionInterface
    {
        /** @var WizardSubmission|null $found */
        $found = $this->find($uuid);

        return $found;
    }

    public function findOneByPaymentReference(string $paymentReference): ?WizardSubmissionInterface
    {
        /** @var WizardSubmission|null $found */
        $found = $this->findOneBy([
            'paymentReference' => $paymentReference,
        ]);

        return $found;
    }

    public function iterateByFormUuid(string $formUuid): iterable
    {
        return $this->createQueryBuilder('s')
            ->andWhere('IDENTITY(s.form) = :formUuid')
            ->setParameter('formUuid', $formUuid)
            ->orderBy('s.createdAt', 'ASC')
            ->getQuery()
            ->toIterable();
    }

    /**
     * @return iterable<WizardSubmission>
     */
    public function iterateForExport(string $formUuid, SubmissionExportFilter $filter): iterable
    {
        $qb = $this->createQueryBuilder('s')
            ->andWhere('IDENTITY(s.form) = :formUuid')
            ->setParameter('formUuid', $formUuid)
            ->orderBy('s.createdAt', 'ASC');

        if ($filter->from !== null) {
            $qb->andWhere('s.createdAt >= :from')->setParameter('from', $filter->from);
        }
        if ($filter->until !== null) {
            $qb->andWhere('s.createdAt < :until')->setParameter('until', $filter->until);
        }
        if ($filter->statuses !== []) {
            $qb->andWhere('s.status IN (:statuses)')
                ->setParameter('statuses', array_map(static fn (PaymentStatus $status): string => $status->value, $filter->statuses));
        }
        if ($filter->minTotalCents !== null) {
            $qb->andWhere('COALESCE(s.totalAmountCents, 0) >= :minTotal')->setParameter('minTotal', $filter->minTotalCents);
        }
        if ($filter->maxTotalCents !== null) {
            $qb->andWhere('COALESCE(s.totalAmountCents, 0) <= :maxTotal')->setParameter('maxTotal', $filter->maxTotalCents);
        }

        return $qb->getQuery()->toIterable();
    }

    /**
     * @return list<array{status: PaymentStatus, currency: string, count: int, cents: int}>
     */
    public function totalsByStatus(string $formUuid): array
    {
        /** @var list<array{status: PaymentStatus|string, currency: string, count: int|string, cents: int|string|null}> $rows */
        $rows = $this->createQueryBuilder('s')
            ->select('s.status AS status', 's.currency AS currency', 'COUNT(s.uuid) AS count', 'SUM(COALESCE(s.totalAmountCents, 0)) AS cents')
            ->andWhere('IDENTITY(s.form) = :formUuid')
            ->setParameter('formUuid', $formUuid)
            ->groupBy('s.status', 's.currency')
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): array => [
            'status' => $row['status'] instanceof PaymentStatus ? $row['status'] : PaymentStatus::from($row['status']),
            'currency' => $row['currency'],
            'count' => (int) $row['count'],
            'cents' => (int) $row['cents'],
        ], $rows);
    }

    /**
     * Selects only the answers, so a report over many submissions does not hydrate entities.
     *
     * @param list<PaymentStatus> $statuses
     * @return iterable<array<string, mixed>>
     */
    public function iterateDataByStatus(string $formUuid, array $statuses): iterable
    {
        $rows = $this->createQueryBuilder('s')
            ->select('s.data AS data')
            ->andWhere('IDENTITY(s.form) = :formUuid')
            ->andWhere('s.status IN (:statuses)')
            ->setParameter('formUuid', $formUuid)
            ->setParameter('statuses', array_map(static fn (PaymentStatus $status): string => $status->value, $statuses))
            ->getQuery()
            ->toIterable();

        foreach ($rows as $row) {
            $data = \is_array($row) ? ($row['data'] ?? null) : null;
            if (\is_array($data)) {
                /** @var array<string, mixed> $data */
                yield $data;
            }
        }
    }

    /**
     * @return array<string, int> sent mails per notification type
     */
    public function sentNotificationCounts(string $formUuid): array
    {
        /** @var list<array{type: string, count: int|string}> $rows */
        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('n.type AS type', 'COUNT(n.id) AS count')
            ->from(SentNotification::class, 'n')
            ->join('n.submission', 's')
            ->andWhere('IDENTITY(s.form) = :formUuid')
            ->setParameter('formUuid', $formUuid)
            ->groupBy('n.type')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['type']] = (int) $row['count'];
        }

        return $counts;
    }

    /**
     * Newest first. The search matches the reference or any answer, e.g. an email address or a name.
     *
     * @return array{items: list<WizardSubmission>, total: int}
     */
    public function findPageForForm(string $formUuid, int $page, int $limit, ?string $search): array
    {
        $qb = $this->createQueryBuilder('s')
            ->andWhere('IDENTITY(s.form) = :formUuid')
            ->setParameter('formUuid', $formUuid);

        if ($search !== null && $search !== '') {
            $qb->andWhere('s.uuid LIKE :search OR s.data LIKE :search')
                ->setParameter('search', '%' . addcslashes($search, '%_\\') . '%');
        }

        $total = (int) (clone $qb)->select('COUNT(s.uuid)')->getQuery()->getSingleScalarResult();

        /** @var list<WizardSubmission> $items */
        $items = $qb->orderBy('s.createdAt', 'DESC')
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return [
            'items' => $items,
            'total' => $total,
        ];
    }

    /**
     * @param list<string> $submissionUuids
     * @return array<string, \DateTimeImmutable> when the notification type was sent, per submission uuid
     */
    public function sentAt(array $submissionUuids, string $type): array
    {
        if ($submissionUuids === []) {
            return [];
        }

        /** @var list<array{uuid: string, sentAt: \DateTimeImmutable}> $rows */
        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('IDENTITY(n.submission) AS uuid', 'n.sentAt AS sentAt')
            ->from(SentNotification::class, 'n')
            ->andWhere('n.submission IN (:uuids)')
            ->andWhere('n.type = :type')
            ->setParameter('uuids', $submissionUuids)
            ->setParameter('type', $type)
            ->getQuery()
            ->getArrayResult();

        $sent = [];
        foreach ($rows as $row) {
            $sent[$row['uuid']] = $row['sentAt'];
        }

        return $sent;
    }

    /**
     * @param list<PaymentStatus> $statuses
     * @return array<string, int> submissions per form uuid
     */
    public function countsPerForm(array $statuses): array
    {
        /** @var list<array{form: string, count: int|string}> $rows */
        $rows = $this->createQueryBuilder('s')
            ->select('IDENTITY(s.form) AS form', 'COUNT(s.uuid) AS count')
            ->andWhere('s.status IN (:statuses)')
            ->setParameter('statuses', array_map(static fn (PaymentStatus $status): string => $status->value, $statuses))
            ->groupBy('s.form')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['form']] = (int) $row['count'];
        }

        return $counts;
    }

    /**
     * @return iterable<WizardSubmission>
     */
    public function iterateCreatedBefore(\DateTimeImmutable $before, ?string $formUuid = null): iterable
    {
        $qb = $this->createQueryBuilder('s')
            ->andWhere('s.createdAt < :before')
            ->setParameter('before', $before)
            ->orderBy('s.createdAt', 'ASC');
        if ($formUuid !== null) {
            $qb->andWhere('IDENTITY(s.form) = :formUuid')->setParameter('formUuid', $formUuid);
        }

        return $qb->getQuery()->toIterable();
    }
}
