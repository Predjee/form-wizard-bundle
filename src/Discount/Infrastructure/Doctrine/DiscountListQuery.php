<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Yiggle\Hive\Discount\Application\Admin\DiscountListQueryInterface;
use Yiggle\Hive\Discount\Domain\Model\DiscountCode;
use Yiggle\Hive\Discount\Domain\Model\DiscountCodeSeries;

/**
 * Pages over two tables without a UNION, which DQL lacks: it reads only the keys of both, merges them and loads the
 * entities of one page. Single codes and series are made by hand, so their keys stay few; the generated codes of a
 * series are never read here.
 *
 * @internal
 */
final readonly class DiscountListQuery implements DiscountListQueryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[\Override]
    public function findPage(int $page, int $limit, ?string $search, array $deniedForms = []): array
    {
        $keys = [
            ...$this->keys($this->codes($search, $deniedForms), 'd', DiscountCode::class),
            ...$this->keys($this->series($search, $deniedForms), 's', DiscountCodeSeries::class),
        ];
        usort($keys, static fn (array $a, array $b): int => [$b['createdAt'], $b['uuid']] <=> [$a['createdAt'], $a['uuid']]);
        $pageKeys = \array_slice($keys, ($page - 1) * $limit, $limit);

        $loaded = [];
        foreach ([DiscountCode::class, DiscountCodeSeries::class] as $class) {
            $uuids = array_values(array_map(
                static fn (array $key): string => $key['uuid'],
                array_filter($pageKeys, static fn (array $key): bool => $key['class'] === $class),
            ));
            if ($uuids === []) {
                continue;
            }
            foreach ($this->entityManager->getRepository($class)->findBy([
                'uuid' => $uuids,
            ]) as $entity) {
                $loaded[$entity->getUuid()] = $entity;
            }
        }

        $items = [];
        foreach ($pageKeys as $key) {
            if (isset($loaded[$key['uuid']])) {
                $items[] = $loaded[$key['uuid']];
            }
        }

        return [
            'items' => $items,
            'total' => \count($keys),
        ];
    }

    #[\Override]
    public function find(string $uuid): DiscountCode|DiscountCodeSeries|null
    {
        $code = $this->entityManager->find(DiscountCode::class, $uuid);
        if ($code instanceof DiscountCode) {
            return $code->getSeries() === null ? $code : null;
        }

        return $this->entityManager->find(DiscountCodeSeries::class, $uuid);
    }

    /**
     * @param list<string> $deniedForms
     */
    private function codes(?string $search, array $deniedForms): QueryBuilder
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->from(DiscountCode::class, 'd')
            ->where('d.series IS NULL');
        if ($search !== null) {
            $qb->andWhere('d.code LIKE :code')->setParameter('code', self::like(DiscountCode::normalize($search)));
        }
        FormsColumnFilter::exclude($qb, 'd.forms', $deniedForms);

        return $qb;
    }

    /**
     * @param list<string> $deniedForms
     */
    private function series(?string $search, array $deniedForms): QueryBuilder
    {
        $qb = $this->entityManager->createQueryBuilder()->from(DiscountCodeSeries::class, 's');
        if ($search !== null) {
            $qb->andWhere('LOWER(s.name) LIKE :name OR EXISTS (SELECT c.uuid FROM ' . DiscountCode::class . ' c WHERE c.series = s AND c.code LIKE :code)')
                ->setParameter('name', self::like(mb_strtolower($search)))
                ->setParameter('code', self::like(DiscountCode::normalize($search)));
        }
        FormsColumnFilter::exclude($qb, 's.forms', $deniedForms);

        return $qb;
    }

    /**
     * @param 'd'|'s'                                                $alias
     * @param class-string<DiscountCode>|class-string<DiscountCodeSeries> $class
     *
     * @return list<array{uuid: string, createdAt: \DateTimeImmutable, class: class-string<DiscountCode>|class-string<DiscountCodeSeries>}>
     */
    private function keys(QueryBuilder $qb, string $alias, string $class): array
    {
        /** @var list<array{uuid: string, createdAt: \DateTimeImmutable}> $rows */
        $rows = $qb->select($alias . '.uuid AS uuid', $alias . '.createdAt AS createdAt')->getQuery()->getArrayResult();

        return array_map(static fn (array $row): array => $row + [
            'class' => $class,
        ], $rows);
    }

    private static function like(string $value): string
    {
        return '%' . addcslashes($value, '%_\\') . '%';
    }
}
