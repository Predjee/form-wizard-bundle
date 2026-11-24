<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Mail\Domain\Model\SentMail;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminQueryInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionListFilter;
use Yiggle\FormWizardBundle\Submission\Application\Export\SubmissionExportFilter;
use Yiggle\FormWizardBundle\Submission\Application\Export\SubmissionExportSourceInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\BaseWizardSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

/**
 * Default repository of the configured submission model (`yiggle_form_wizard.objects.submission`).
 *
 * @extends ServiceEntityRepository<BaseWizardSubmission>
 */
class WizardSubmissionRepository extends ServiceEntityRepository implements WizardSubmissionRepositoryInterface, SubmissionAdminQueryInterface, SubmissionExportSourceInterface
{
    /**
     * @param class-string<BaseWizardSubmission> $entityClass
     */
    public function __construct(
        ManagerRegistry $registry,
        #[Autowire(param: 'yiggle_form_wizard.model.submission.class')]
        string $entityClass,
    ) {
        parent::__construct($registry, $entityClass);
    }

    public function save(WizardSubmissionInterface $submission, bool $flush = true): void
    {
        if (! $submission instanceof BaseWizardSubmission) {
            throw new \InvalidArgumentException(sprintf('Expected a subclass of %s, got %s.', BaseWizardSubmission::class, $submission::class));
        }

        $this->getEntityManager()->persist($submission);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(WizardSubmissionInterface $submission): void
    {
        $this->getEntityManager()->remove($submission);
        $this->getEntityManager()->flush();
    }

    public function findByUuid(string $uuid): ?WizardSubmissionInterface
    {
        /** @var WizardSubmissionInterface|null $found */
        $found = $this->find($uuid);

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
     * @return iterable<WizardSubmissionInterface>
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
     * @return array{items: list<WizardSubmissionInterface>, total: int}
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

        /** @var list<WizardSubmissionInterface> $items */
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
            ->from(SentMail::class, 'n')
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
            ->from(SentMail::class, 'n')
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
     * @return iterable<WizardSubmissionInterface>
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
