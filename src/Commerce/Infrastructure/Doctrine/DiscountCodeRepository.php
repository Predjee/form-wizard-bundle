<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\DiscountCodeRepositoryInterface;

/**
 * @internal
 *
 * @extends ServiceEntityRepository<DiscountCode>
 */
final class DiscountCodeRepository extends ServiceEntityRepository implements DiscountCodeRepositoryInterface
{
    private const int LOOKUP_CHUNK = 500;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DiscountCode::class);
    }

    #[\Override]
    public function add(DiscountCode $code): void
    {
        $this->getEntityManager()->persist($code);
    }

    #[\Override]
    public function remove(DiscountCode $code): void
    {
        $this->getEntityManager()->remove($code);
    }

    #[\Override]
    public function findByUuid(string $uuid): ?DiscountCode
    {
        return $this->find($uuid);
    }

    #[\Override]
    public function findByCode(string $code): ?DiscountCode
    {
        $code = DiscountCode::normalize($code);

        return $code === '' ? null : $this->findOneBy([
            'code' => $code,
        ]);
    }

    #[\Override]
    public function existingCodes(array $codes): array
    {
        $existing = [];
        foreach (array_chunk($codes, self::LOOKUP_CHUNK) as $chunk) {
            /** @var list<string> $found */
            $found = $this->createQueryBuilder('d')
                ->select('d.code')
                ->where('d.code IN (:codes)')
                ->setParameter('codes', $chunk, ArrayParameterType::STRING)
                ->getQuery()
                ->getSingleColumnResult();
            array_push($existing, ...$found);
        }

        return $existing;
    }

    // One UPDATE with the limit in its WHERE clause, so two payments at the same moment cannot both take the last use.
    #[\Override]
    public function recordUse(string $code, string $submissionUuid): bool
    {
        $updated = $this->getEntityManager()->createQueryBuilder()
            ->update(DiscountCode::class, 'd')
            ->set('d.uses', 'd.uses + 1')
            ->set('d.usedBy', ':submission')
            ->set('d.heldBy', 'NULL')
            ->set('d.heldUntil', 'NULL')
            ->where('d.code = :code')
            ->andWhere('d.maxUses IS NULL OR d.uses < d.maxUses')
            ->setParameter('code', DiscountCode::normalize($code))
            ->setParameter('submission', $submissionUuid)
            ->getQuery()
            ->execute();

        return $updated === 1;
    }

    // One UPDATE that only matches a free code, so two visitors paying at the same moment cannot both hold it.
    #[\Override]
    public function hold(string $code, string $holder, \DateTimeImmutable $until, \DateTimeImmutable $now): bool
    {
        $updated = $this->getEntityManager()->createQueryBuilder()
            ->update(DiscountCode::class, 'd')
            ->set('d.heldBy', ':holder')
            ->set('d.heldUntil', ':until')
            ->where('d.code = :code')
            ->andWhere('d.maxUses IS NULL OR d.uses < d.maxUses')
            ->andWhere('d.heldBy IS NULL OR d.heldBy = :holder OR d.heldUntil < :now')
            ->setParameter('code', DiscountCode::normalize($code))
            ->setParameter('holder', $holder)
            ->setParameter('until', $until, Types::DATETIME_IMMUTABLE)
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->execute();

        return $updated === 1;
    }

    #[\Override]
    public function release(string $code, string $holder): void
    {
        $this->getEntityManager()->createQueryBuilder()
            ->update(DiscountCode::class, 'd')
            ->set('d.heldBy', 'NULL')
            ->set('d.heldUntil', 'NULL')
            ->where('d.code = :code')
            ->andWhere('d.heldBy = :holder')
            ->setParameter('code', DiscountCode::normalize($code))
            ->setParameter('holder', $holder)
            ->getQuery()
            ->execute();
    }

    #[\Override]
    public function findPage(int $page, int $limit, ?string $search, ?string $seriesUuid = null, array $deniedForms = []): array
    {
        $qb = $this->createQueryBuilder('d');
        if ($seriesUuid === null) {
            $qb->andWhere('d.series IS NULL');
        } else {
            $qb->andWhere('IDENTITY(d.series) = :series')->setParameter('series', $seriesUuid);
        }
        if ($search !== null && $search !== '') {
            $qb->andWhere('d.code LIKE :search')->setParameter('search', '%' . addcslashes(DiscountCode::normalize($search), '%_\\') . '%');
        }
        FormsColumnFilter::exclude($qb, 'd.forms', $deniedForms);

        $total = (int) (clone $qb)->select('COUNT(d.uuid)')->getQuery()->getSingleScalarResult();

        /** @var list<DiscountCode> $items */
        $items = $qb->orderBy('d.createdAt', 'DESC')
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return [
            'items' => $items,
            'total' => $total,
        ];
    }

    #[\Override]
    public function usageBySeries(array $seriesUuids): array
    {
        if ($seriesUuids === []) {
            return [];
        }

        /** @var list<array{series: string, total: int|string, used: int|string|null}> $rows */
        $rows = $this->createQueryBuilder('d')
            ->select('IDENTITY(d.series) AS series', 'COUNT(d.uuid) AS total', 'SUM(CASE WHEN d.uses > 0 THEN 1 ELSE 0 END) AS used')
            ->where('IDENTITY(d.series) IN (:series)')
            ->setParameter('series', $seriesUuids, ArrayParameterType::STRING)
            ->groupBy('d.series')
            ->getQuery()
            ->getArrayResult();

        $usage = [];
        foreach ($rows as $row) {
            $usage[$row['series']] = [
                'total' => (int) $row['total'],
                'used' => (int) $row['used'],
            ];
        }

        return $usage;
    }

    #[\Override]
    public function iterateSeries(string $seriesUuid): iterable
    {
        /** @var iterable<DiscountCode> $codes */
        $codes = $this->createQueryBuilder('d')
            ->where('IDENTITY(d.series) = :series')
            ->setParameter('series', $seriesUuid)
            ->orderBy('d.createdAt', 'ASC')
            ->addOrderBy('d.code', 'ASC')
            ->getQuery()
            ->toIterable();

        return $codes;
    }

    #[\Override]
    public function removeSeriesCodes(string $seriesUuid): void
    {
        $this->getEntityManager()->createQueryBuilder()
            ->delete(DiscountCode::class, 'd')
            ->where('IDENTITY(d.series) = :series')
            ->setParameter('series', $seriesUuid)
            ->getQuery()
            ->execute();
    }
}
