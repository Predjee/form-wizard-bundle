<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\Query\Expr\Comparison;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\Hive\Form\Domain\Definition\FormDefinition;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminQueryInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAnswerSourceInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionListFilter;
use Yiggle\Hive\Submission\Application\Export\SubmissionExportFilter;
use Yiggle\Hive\Submission\Application\Export\SubmissionExportSourceInterface;
use Yiggle\Hive\Submission\Domain\Model\FormDefinitionRecord;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionReference;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;

/**
 * @extends ServiceEntityRepository<Submission>
 *
 * @internal
 */
final class SubmissionRepository extends ServiceEntityRepository implements SubmissionRepositoryInterface, SubmissionAdminQueryInterface, SubmissionExportSourceInterface, SubmissionAnswerSourceInterface
{
    private const int EXPORT_BATCH = 200;

    private const int MAX_SEARCH_WORDS = 5;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Submission::class);
    }

    public function save(SubmissionInterface $submission, bool $flush = true): void
    {
        if (! $submission instanceof Submission) {
            throw new \InvalidArgumentException(sprintf('Expected a %s, got %s.', Submission::class, $submission::class));
        }

        $this->getEntityManager()->persist($submission);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(SubmissionInterface $submission): void
    {
        $this->getEntityManager()->remove($submission);
    }

    public function findByUuid(string $uuid): ?SubmissionInterface
    {
        return $this->find($uuid);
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
            yield $row['data'];
        }
    }

    /**
     * Pages by (createdAt, uuid) instead of an offset, so every batch costs one indexed query, and detaches each
     * batch before loading the next.
     *
     * @return iterable<list<SubmissionInterface>>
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
     * @return array{items: list<SubmissionInterface>, total: int}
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
     * @return iterable<SubmissionInterface>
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

    /**
     * @return list<FormDefinition>
     *
     * @internal port of the CSV export, not part of the repository's public API
     */
    public function definitionsForExport(string $formUuid, SubmissionExportFilter $filter): array
    {
        $hashes = $this->exportQuery($formUuid, $filter)
            ->select('DISTINCT IDENTITY(s.definition)')
            ->andWhere('s.definition IS NOT NULL')
            ->getQuery()
            ->getSingleColumnResult();
        if ($hashes === []) {
            return [];
        }

        $records = $this->getEntityManager()->createQueryBuilder()
            ->select('d')
            ->from(FormDefinitionRecord::class, 'd')
            ->where('d.hash IN (:hashes)')
            ->setParameter('hashes', $hashes)
            ->orderBy('d.createdAt', 'DESC')
            ->addOrderBy('d.hash', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(static fn (FormDefinitionRecord $record): FormDefinition => $record->definition(), $records);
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
            $matches = $qb->expr()->orX(
                new Comparison('LOWER(s.reference)', 'LIKE', ':word' . $index),
                new Comparison('s.uuid', 'LIKE', ':word' . $index),
                new Comparison('LOWER(s.data)', 'LIKE', ':word' . $index),
                new Comparison('LOWER(s.data)', 'LIKE', ':escaped' . $index),
            );
            $reference = SubmissionReference::normalize($word);
            if ($reference !== null) {
                $matches->add(new Comparison('s.reference', '=', ':reference' . $index));
                $qb->setParameter('reference' . $index, $reference);
            }
            $qb->andWhere($matches)
                ->setParameter('word' . $index, self::like($word))
                ->setParameter('escaped' . $index, self::like($escaped));
        }

        return $qb;
    }

    /**
     * @param array{\DateTimeImmutable, string}|null $after
     *
     * @return list<SubmissionInterface>
     */
    private function exportBatchAfter(string $formUuid, SubmissionExportFilter $filter, ?array $after): array
    {
        $qb = $this->exportQuery($formUuid, $filter)
            ->orderBy('s.createdAt', 'ASC')
            ->addOrderBy('s.uuid', 'ASC')
            ->setMaxResults(self::EXPORT_BATCH);

        if ($after !== null) {
            $qb->andWhere('s.createdAt > :afterCreated OR (s.createdAt = :afterCreated AND s.uuid > :afterUuid)')
                ->setParameter('afterCreated', $after[0], Types::DATETIME_IMMUTABLE)
                ->setParameter('afterUuid', $after[1]);
        }

        return $qb->getQuery()->getResult();
    }

    private function exportQuery(string $formUuid, SubmissionExportFilter $filter): QueryBuilder
    {
        $qb = $this->createQueryBuilder('s')
            ->andWhere('IDENTITY(s.form) = :formUuid')
            ->setParameter('formUuid', $formUuid);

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
        if ($filter->minTotalMinor !== null) {
            $qb->andWhere('COALESCE(s.totalAmountMinor, 0) >= :minTotal')->setParameter('minTotal', $filter->minTotalMinor);
        }
        if ($filter->maxTotalMinor !== null) {
            $qb->andWhere('COALESCE(s.totalAmountMinor, 0) <= :maxTotal')->setParameter('maxTotal', $filter->maxTotalMinor);
        }

        return $qb;
    }
}
