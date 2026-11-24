<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Persistence\Doctrine\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\FormWizardBundle\Application\Contract\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Application\Export\SubmissionExportFilter;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Domain\Entity\SentNotification;
use Yiggle\FormWizardBundle\Domain\Entity\WizardSubmission;
use Yiggle\FormWizardBundle\Domain\Submission\SubmissionStatus;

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

    public function findPaymentByProviderReference(string $providerReference): ?SubmissionPayment
    {
        return $this->getEntityManager()->getRepository(SubmissionPayment::class)->findOneBy([
            'providerReference' => $providerReference,
        ]);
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
                ->setParameter('statuses', array_map(static fn (SubmissionStatus $status): string => $status->value, $filter->statuses));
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
     * Newest first. The search matches the reference or any answer, e.g. an email address or a name.
     *
     * @return array{items: list<WizardSubmission>, total: int}
     */
    public function findPageForForm(string $formUuid, int $page, int $limit, ?string $search, SubmissionListFilter $filter = new SubmissionListFilter()): array
    {
        $qb = $this->createQueryBuilder('s')
            ->andWhere('IDENTITY(s.form) = :formUuid')
            ->setParameter('formUuid', $formUuid);

        if ($filter->statuses !== []) {
            $qb->andWhere('s.status IN (:statuses)')->setParameter('statuses', $filter->statuses);
        }
        if ($filter->from !== null) {
            $qb->andWhere('s.createdAt >= :from')->setParameter('from', $filter->from);
        }
        if ($filter->until !== null) {
            $qb->andWhere('s.createdAt < :until')->setParameter('until', $filter->until);
        }
        if ($filter->handled !== null) {
            $qb->andWhere($filter->handled ? 's.handledAt IS NOT NULL' : 's.handledAt IS NULL');
        }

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
     * @return array<string, \DateTimeImmutable> when each notification type was sent for one submission
     */
    public function notificationsFor(string $submissionUuid): array
    {
        /** @var list<array{type: string, sentAt: \DateTimeImmutable}> $rows */
        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('n.type AS type', 'n.sentAt AS sentAt')
            ->from(SentNotification::class, 'n')
            ->andWhere('n.submission = :uuid')
            ->setParameter('uuid', $submissionUuid)
            ->orderBy('n.sentAt', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, 'sentAt', 'type');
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
     * Finished submissions whose confirmation was never logged: still queued, failed or lost. Oldest first.
     *
     * @return list<WizardSubmission>
     */
    public function findUnconfirmed(string $type, \DateTimeImmutable $createdBefore, int $limit): array
    {
        /** @var list<WizardSubmission> $items */
        $items = $this->unconfirmed($type, $createdBefore)
            ->orderBy('s.createdAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $items;
    }

    public function countUnconfirmed(string $type, \DateTimeImmutable $createdBefore): int
    {
        return (int) $this->unconfirmed($type, $createdBefore)
            ->select('COUNT(s.uuid)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Payments started in the window that never got a final status, which usually means a missed webhook.
     */
    public function countOpenPayments(\DateTimeImmutable $createdAfter, \DateTimeImmutable $createdBefore): int
    {
        return (int) $this->getEntityManager()->createQueryBuilder()
            ->select('COUNT(p.id)')
            ->from(SubmissionPayment::class, 'p')
            ->andWhere('p.status IN (:statuses)')
            ->andWhere('p.providerReference IS NOT NULL')
            ->andWhere('p.createdAt >= :after')
            ->andWhere('p.createdAt < :before')
            ->setParameter('statuses', [PaymentStatus::Open->value, PaymentStatus::Pending->value])
            ->setParameter('after', $createdAfter)
            ->setParameter('before', $createdBefore)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return array<string, int> submissions created since the date, per submission status value
     */
    public function countsByStatusSince(\DateTimeImmutable $since): array
    {
        /** @var list<array{status: SubmissionStatus|string, count: int|string}> $rows */
        $rows = $this->createQueryBuilder('s')
            ->select('s.status AS status', 'COUNT(s.uuid) AS count')
            ->andWhere('s.createdAt >= :since')
            ->setParameter('since', $since)
            ->groupBy('s.status')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $status = $row['status'] instanceof SubmissionStatus ? $row['status']->value : $row['status'];
            $counts[$status] = (int) $row['count'];
        }

        return $counts;
    }

    /**
     * @return array<string, int> mails sent since the date, per notification type
     */
    public function sentNotificationCountsSince(\DateTimeImmutable $since): array
    {
        /** @var list<array{type: string, count: int|string}> $rows */
        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('n.type AS type', 'COUNT(n.id) AS count')
            ->from(SentNotification::class, 'n')
            ->andWhere('n.sentAt >= :since')
            ->setParameter('since', $since)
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

    private function unconfirmed(string $type, \DateTimeImmutable $createdBefore): QueryBuilder
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.status = :completed')
            ->andWhere('s.createdAt < :before')
            ->andWhere(\sprintf('NOT EXISTS (SELECT n.id FROM %s n WHERE n.submission = s AND n.type = :type)', SentNotification::class))
            ->setParameter('completed', SubmissionStatus::Completed->value)
            ->setParameter('before', $createdBefore)
            ->setParameter('type', $type);
    }
}
