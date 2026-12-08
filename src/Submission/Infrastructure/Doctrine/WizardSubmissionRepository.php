<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\Query\Expr\Comparison;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminQueryInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAnswerSourceInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionListFilter;
use Yiggle\Hive\Submission\Application\Export\SubmissionExportFilter;
use Yiggle\Hive\Submission\Application\Export\SubmissionExportSourceInterface;
use Yiggle\Hive\Submission\Domain\Model\BaseWizardSubmission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\Hive\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

/**
 * Default repository of the configured submission model (`yiggle_hive.objects.submission`).
 *
 * @extends ServiceEntityRepository<BaseWizardSubmission>
 *
 * Extend it for own queries (`objects.*.repository`); inject the repository interface, not this class.
 *
 * @api
 */
class WizardSubmissionRepository extends ServiceEntityRepository implements WizardSubmissionRepositoryInterface, SubmissionAdminQueryInterface, SubmissionExportSourceInterface, SubmissionAnswerSourceInterface
{
    private const int EXPORT_BATCH = 200;

    private const int MAX_SEARCH_WORDS = 5;

    /**
     * @param class-string<BaseWizardSubmission> $entityClass
     */
    public function __construct(
        ManagerRegistry $registry,
        #[Autowire(param: 'yiggle_hive.model.submission.class')]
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
     * @internal port of the field usage in the admin, not part of the repository's public API
     */
    public function iterateAnswersByFormUuid(string $formUuid): iterable
    {
        $rows = $this->createQueryBuilder('s')
            ->select('s.data')
            ->andWhere('IDENTITY(s.form) = :formUuid')
            ->setParameter('formUuid', $formUuid)
            ->getQuery()
            ->toIterable([], AbstractQuery::HYDRATE_ARRAY);

        foreach ($rows as $row) {
            /** @var array{data: array<string, mixed>} $row */
            yield $row['data'];
        }
    }

    /**
     * Pages by (createdAt, uuid) instead of an offset, so every batch costs one indexed query, and detaches each
     * batch before loading the next.
     *
     * @return iterable<list<WizardSubmissionInterface>>
     *
     * @internal port of the CSV export, not part of the repository's public API
     */
    public function batchesForExport(string $formUuid, SubmissionExportFilter $filter): iterable
    {
        $em = $this->getEntityManager();
        $after = null;

        do {
            $batch = $this->exportBatchAfter($formUuid, $filter, $after);
            if ($batch === []) {
                return;
            }

            yield $batch;

            $last = $batch[array_key_last($batch)];
            $after = [$last->getCreatedAt(), $last->getUuid()];
            foreach ($batch as $submission) {
                $em->detach($submission);
            }
        } while (\count($batch) === self::EXPORT_BATCH);
    }

    /**
     * Newest first. The search matches the reference or any answer, e.g. an email address or a name.
     *
     * @return array{items: list<WizardSubmissionInterface>, total: int}
     *
     * @internal port of the admin submission list, not part of the repository's public API
     */
    public function findPageForForm(string $formUuid, int $page, int $limit, ?string $search, SubmissionListFilter $filter = new SubmissionListFilter()): array
    {
        $qb = $this->queryForForm($formUuid, $search, $filter);
        if ($qb === null) {
            return [
                'items' => [],
                'total' => 0,
            ];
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
     * @internal port of the admin inbox counts, not part of the repository's public API
     */
    public function countForForm(string $formUuid, ?string $search, SubmissionListFilter $filter): int
    {
        $qb = $this->queryForForm($formUuid, $search, $filter);

        return $qb === null ? 0 : (int) $qb->select('COUNT(s.uuid)')->getQuery()->getSingleScalarResult();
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

    private static function like(string $value): string
    {
        return '%' . addcslashes($value, '%_\\') . '%';
    }

    /**
     * Null when the filter can match nothing, so no query runs with an empty IN list.
     */
    private function queryForForm(string $formUuid, ?string $search, SubmissionListFilter $filter): ?QueryBuilder
    {
        if ($filter->matchesNothing()) {
            return null;
        }

        $qb = $this->createQueryBuilder('s')
            ->andWhere('IDENTITY(s.form) = :formUuid')
            ->setParameter('formUuid', $formUuid);

        if ($filter->uuids !== null) {
            $qb->andWhere('s.uuid IN (:uuids)')->setParameter('uuids', $filter->uuids);
        }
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

        // Every word must occur somewhere, so "Anna de Vries" finds a first and a last name stored apart. The JSON
        // column compares binary on MySQL and MariaDB, so both sides are lowered; MariaDB keeps the JSON text as
        // Doctrine wrote it, with letters such as "ë" escaped, so that form is searched as well.
        foreach (array_slice(preg_split('/\s+/u', mb_strtolower(trim($search ?? '')), -1, \PREG_SPLIT_NO_EMPTY) ?: [], 0, self::MAX_SEARCH_WORDS) as $index => $word) {
            $escaped = substr(json_encode($word, \JSON_THROW_ON_ERROR), 1, -1);
            $qb->andWhere($qb->expr()->orX(
                new Comparison('s.uuid', 'LIKE', ':word' . $index),
                new Comparison('LOWER(s.data)', 'LIKE', ':word' . $index),
                new Comparison('LOWER(s.data)', 'LIKE', ':escaped' . $index),
            ))
                ->setParameter('word' . $index, self::like($word))
                ->setParameter('escaped' . $index, self::like($escaped));
        }

        return $qb;
    }

    /**
     * @param array{\DateTimeImmutable, string}|null $after
     *
     * @return list<WizardSubmissionInterface>
     */
    private function exportBatchAfter(string $formUuid, SubmissionExportFilter $filter, ?array $after): array
    {
        $qb = $this->createQueryBuilder('s')
            ->andWhere('IDENTITY(s.form) = :formUuid')
            ->setParameter('formUuid', $formUuid)
            ->orderBy('s.createdAt', 'ASC')
            ->addOrderBy('s.uuid', 'ASC')
            ->setMaxResults(self::EXPORT_BATCH);

        if ($after !== null) {
            $qb->andWhere('s.createdAt > :afterCreated OR (s.createdAt = :afterCreated AND s.uuid > :afterUuid)')
                ->setParameter('afterCreated', $after[0], Types::DATETIME_IMMUTABLE)
                ->setParameter('afterUuid', $after[1]);
        }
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

        /** @var list<WizardSubmissionInterface> */
        return $qb->getQuery()->getResult();
    }
}
