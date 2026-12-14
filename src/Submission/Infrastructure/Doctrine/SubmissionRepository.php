<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\Query\Expr\Andx;
use Doctrine\ORM\Query\Expr\Comparison;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\Hive\Form\Domain\Definition\FormDefinition;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminQueryInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAnswerSourceInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionListFilter;
use Yiggle\Hive\Submission\Application\Export\SubmissionExportFilter;
use Yiggle\Hive\Submission\Application\Export\SubmissionExportSourceInterface;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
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
     * Newest first. The search matches the reference or any answer as the editor reads it, e.g. an email address or a
     * name.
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
     * @template K of array-key
     *
     * @param array<K, SubmissionListFilter> $filters
     *
     * @return array<K, int>
     *
     * @internal port of the admin inbox counts, not part of the repository's public API
     */
    public function countsForForm(string $formUuid, ?string $search, array $filters): array
    {
        $qb = $this->searchForForm($formUuid, $search);
        $selects = [];
        foreach (array_values($filters) as $index => $filter) {
            if ($filter->matchesNothing()) {
                continue;
            }
            $condition = $this->filterCondition($qb, $filter, 'f' . $index . '_');
            $selects['c' . $index] = $condition === null ? 'COUNT(s.uuid)' : 'SUM(CASE WHEN ' . $condition . ' THEN 1 ELSE 0 END)';
        }
        $row = [];
        if ($selects !== []) {
            $qb->select(implode(', ', array_map(static fn (string $select, string $alias): string => $select . ' AS ' . $alias, $selects, array_keys($selects))));
            $row = $qb->getQuery()->getSingleResult(AbstractQuery::HYDRATE_SCALAR);
        }

        $counts = [];
        $index = 0;
        foreach ($filters as $key => $filter) {
            $counts[$key] = (int) ($row['c' . $index++] ?? 0);
        }

        return $counts;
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

        $qb = $this->searchForForm($formUuid, $search);
        $condition = $this->filterCondition($qb, $filter, '');

        return $condition === null ? $qb : $qb->andWhere($condition);
    }

    /**
     * Every word must occur somewhere, so "Anna de Vries" finds a first and a last name stored apart.
     */
    private function searchForForm(string $formUuid, ?string $search): QueryBuilder
    {
        $qb = $this->createQueryBuilder('s')
            ->andWhere('IDENTITY(s.form) = :formUuid')
            ->setParameter('formUuid', $formUuid);

        foreach (array_slice(preg_split('/\s+/u', mb_strtolower(trim($search ?? '')), -1, \PREG_SPLIT_NO_EMPTY) ?: [], 0, self::MAX_SEARCH_WORDS) as $index => $word) {
            $matches = $qb->expr()->orX(new Comparison('s.searchText', 'LIKE', ':word' . $index));
            $reference = SubmissionReference::normalize($word);
            if ($reference !== null) {
                $matches->add(new Comparison('s.reference', '=', ':reference' . $index));
                $qb->setParameter('reference' . $index, $reference);
            }
            $qb->andWhere($matches)->setParameter('word' . $index, self::like($word));
        }

        return $qb;
    }

    /**
     * The filter as one condition, with its parameters set on the query under the given prefix; null when it filters
     * nothing.
     */
    private function filterCondition(QueryBuilder $qb, SubmissionListFilter $filter, string $prefix): ?Andx
    {
        $condition = $qb->expr()->andX();
        if ($filter->uuids !== null) {
            $condition->add($qb->expr()->in('s.uuid', ':' . $prefix . 'uuids'));
            $qb->setParameter($prefix . 'uuids', $filter->uuids);
        }
        if ($filter->statuses !== []) {
            $condition->add($qb->expr()->in('s.status', ':' . $prefix . 'statuses'));
            $qb->setParameter($prefix . 'statuses', $filter->statuses);
        }
        if ($filter->from !== null) {
            $condition->add(new Comparison('s.createdAt', Comparison::GTE, ':' . $prefix . 'from'));
            $qb->setParameter($prefix . 'from', $filter->from);
        }
        if ($filter->until !== null) {
            $condition->add(new Comparison('s.createdAt', Comparison::LT, ':' . $prefix . 'until'));
            $qb->setParameter($prefix . 'until', $filter->until);
        }
        if ($filter->handled !== null) {
            $marked = new Comparison('s.handledAt', $filter->handled ? 'IS NOT' : 'IS', 'NULL');
            if ($filter->stillToDo === []) {
                $condition->add($marked);
            } else {
                $qb->setParameter($prefix . 'stillToDo', $filter->stillToDo);
                $condition->add($filter->handled
                    ? $qb->expr()->andX($marked, $qb->expr()->notIn('s.uuid', ':' . $prefix . 'stillToDo'))
                    : $qb->expr()->orX($marked, $qb->expr()->in('s.uuid', ':' . $prefix . 'stillToDo')));
            }
        }
        $index = 0;
        foreach ($filter->answers as $question => $values) {
            ++$index;
            $anyOf = $qb->expr()->orX();
            foreach ($values as $valueIndex => $value) {
                $parameter = $prefix . 'answer' . $index . '_' . $valueIndex;
                $anyOf->add(new Comparison('s.answerKeys', 'LIKE', ':' . $parameter));
                $qb->setParameter($parameter, self::like(AnswerKeys::needle($question, $value)));
            }
            $condition->add($anyOf);
        }

        return $condition->count() === 0 ? null : $condition;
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
